<?php

namespace App\Console\Commands;

use App\Services\FuelChange;
use App\Services\SectionContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Validator;

class RefreshMoney extends Command
{
    protected $signature = 'pesolens:refresh {--fx : Check only daily official exchange rates} {--news : Three-hour publisher headlines and confirmed fuel reports} {--direct-news : Retry news without cached or metered sources} {--crypto : Hourly indicative cryptocurrency quotes} {--context : Official source context for all sections} {--daily : Daily official economy, budget, bank and energy sources} {--fuel : DOE oil monitor reports only}';

    protected $description = 'Refresh cached economy, budgets, banks, energy news or daily BSP rates';

    public function handle(): int
    {
        $modes = array_values(array_filter(['fx', 'news', 'crypto', 'context', 'daily', 'fuel'], fn ($mode) => $this->option($mode)));
        if (count($modes) > 1) {
            $this->error('Choose one refresh mode.');

            return self::FAILURE;
        }
        $mode = $modes[0] ?? 'weekly';
        if ($this->option('direct-news') && $mode !== 'news') {
            $this->error('--direct-news requires --news.');

            return self::FAILURE;
        }
        $lock = Cache::lock('pesolens-money-'.$mode, 2400);
        if (! $lock->get()) {
            $this->warn('Refresh failed: busy');

            return self::FAILURE;
        }
        $stage = 'collector';
        try {
            $output = storage_path('app/private/money-'.$mode.'.json');
            $result = Process::timeout(1800)->env(array_merge(config('sahodcheck.crawl4ai'), config('sahodcheck.llamaparse'), ['PYTHONUTF8' => '1']))->run([
                config('sahodcheck.python'), base_path('../../services/ingestion/money.py'), '--mode', $mode,
                ...($mode === 'daily' && config('sahodcheck.hosted_refresh') ? ['--skip-oil-monitor'] : []),
                ...($this->option('direct-news') ? ['--direct-news'] : []),
                '--output', $output, '--cache', storage_path('app/private/money-cache'),
            ]);
            if (! $result->successful()) {
                throw new \RuntimeException('Ingestion process failed. Published data retained.');
            }
            $stage = 'validation';
            $data = json_decode(file_get_contents($output), true, 512, JSON_THROW_ON_ERROR);
            Validator::make($data, [
                'records' => 'present|array|max:3000', 'checks' => 'required|array|max:160',
                'checks.*.name' => 'required|string|max:200',
                'checks.*.status' => 'required|in:ok,review,failed', 'checks.*.url' => 'required|url:https',
                'checks.*.checked_at' => 'required|date', 'checks.*.next_check_at' => 'required|date',
            ])->validate();
            $rules = [
                'records.*.kind' => 'required|in:fx,economy,budget,bank_transfer,bank_savings,bank_fee,institution,fuel,fuel_news,news,document,tax_rule,crypto,crypto_history,source_context',
                'records.*.key' => 'required|string|max:200', 'records.*.title' => 'required|string|max:500',
                'records.*.source_url' => 'required|url:https', 'records.*.source_name' => 'required|string|max:200',
                'records.*.period' => 'nullable|string|max:60', 'records.*.value' => 'nullable|numeric|between:-100000000000000,100000000000000',
                'records.*.stage' => 'sometimes|in:proposal,house_approved,senate_approved,bicameral,enacted',
            ];
            if ($mode === 'news') {
                $data = $this->validateNews($data, $rules);
            } else {
                Validator::make($data, $rules)->validate();
            }
            foreach ($data['records'] as $record) {
                if ($record['kind'] === 'source_context') {
                    SectionContext::validateRecord($record);
                }
            }
            $stage = 'database';
            $newsPublished = DB::transaction(function () use ($data) {
                foreach ($data['checks'] as $check) {
                    $rows = collect($data['records'])->where('source_name', $check['name'])->values()->all();
                    usort($rows, fn ($a, $b) => strcmp(($a['kind'] ?? '').($a['key'] ?? '').($a['period'] ?? ''), ($b['kind'] ?? '').($b['key'] ?? '').($b['period'] ?? '')));
                    $key = SectionContext::sourceKey($check['url'], $check['name']);
                    $state = DB::table('scraper_runs')->where('source_key', $key)->first();
                    $digest = $check['status'] === 'ok' ? hash('sha256', json_encode($rows, JSON_PRESERVE_ZERO_FRACTION)) : $state?->last_payload_hash;
                    DB::table('scraper_runs')->updateOrInsert(['source_key' => $key], [
                        'source_label' => $check['name'], 'cadence' => strtoupper($check['cadence']), 'last_payload_hash' => $digest,
                        'last_checked_at' => Carbon::parse($check['checked_at']),
                        'last_data_changed_at' => $digest && $digest !== $state?->last_payload_hash ? Carbon::parse($check['checked_at']) : $state?->last_data_changed_at,
                        'status' => strtoupper($check['status']), 'error_message' => $check['message'] ?? null,
                    ]);
                    DB::table('money_sources')->updateOrInsert(['fingerprint' => $key], [
                        'name' => $check['name'], 'url' => $check['url'], 'cadence' => $check['cadence'], 'status' => $check['status'],
                        'message' => $check['message'] ?? null, 'sha256' => $check['sha256'] ?? null, 'cached' => $check['cached'],
                        'checked_at' => Carbon::parse($check['checked_at']), 'next_check_at' => Carbon::parse($check['next_check_at']),
                    ]);
                }
                $records = [];
                foreach ($data['records'] as $row) {
                    $source = collect($data['checks'])->firstWhere('name', $row['source_name']);
                    if (! $source || $source['status'] !== 'ok') {
                        continue;
                    }
                    if (($row['kind'] === 'fuel' && ! FuelChange::valid($row)) || (in_array($row['kind'], ['fx', 'economy', 'crypto']) && (! isset($row['value']) || empty($row['period'])))) {
                        throw new \RuntimeException('Observation missing value or period');
                    }
                    if ($row['kind'] === 'fx' && ($row['value'] <= 0 || $row['value'] > 100000 || $row['period'] > now('Asia/Manila')->toDateString())) {
                        throw new \RuntimeException('Invalid exchange-rate observation');
                    }
                    if (in_array($row['kind'], ['bank_transfer', 'bank_savings'])) {
                        $row['observed_at'] = $source['checked_at'];
                        $row['period'] = Carbon::parse($source['checked_at'])->timezone('Asia/Manila')->toDateString();
                    }
                    $fingerprint = hash('sha256', json_encode([$row['kind'], $row['key'], $row['period'] ?? '', $row['source_name']]));
                    $records[$fingerprint] = [
                        'fingerprint' => $fingerprint,
                        'kind' => $row['kind'], 'record_key' => $row['key'], 'period' => $row['period'] ?? '', 'title' => $row['title'],
                        'source_url' => $row['source_url'], 'source_name' => $row['source_name'], 'payload' => json_encode($row),
                        'checked_at' => Carbon::parse($source['checked_at']),
                    ];
                }
                foreach (array_chunk(array_values($records), 100) as $rows) {
                    DB::table('money_records')->upsert($rows, ['fingerprint'], ['kind', 'record_key', 'period', 'title', 'source_url', 'source_name', 'payload', 'checked_at']);
                }
                // Keep a bounded quote history; provider outages leave the last published quotes intact.
                if (collect($records)->contains(fn ($row) => $row['kind'] === 'crypto')) {
                    DB::table('money_records')->where('kind', 'crypto')->where('checked_at', '<', now()->subDays(7))->delete();
                }

                return collect($records)->contains('kind', 'news');
            });
            $issues = collect($data['checks'])->where('status', '!=', 'ok')->count();
            $this->info(count($data['records']).' records processed; '.$issues.' sources unavailable or awaiting parser review.');

            if ($issues === count($data['checks']) || ($mode === 'news' && ! $newsPublished)) {
                $this->error('Refresh failed: no usable sources');

                return self::FAILURE;
            }

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Refresh failed: '.$stage);

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function validateNews(array $data, array $rules): array
    {
        // Validate publishers independently so one malformed batch cannot block every feed.
        $rules['records.*.kind'] = 'required|in:news,fuel_news,economy';
        $groups = collect($data['records'])->groupBy('source_name');
        $data['records'] = [];
        foreach ($data['checks'] as $i => $check) {
            $rows = $groups->get($check['name']);
            if (! $rows || $check['status'] !== 'ok') {
                continue;
            }
            if (Validator::make(['records' => $rows->all()], $rules)->fails()) {
                $data['checks'][$i]['status'] = 'review';
                $data['checks'][$i]['message'] = 'Publisher records failed validation.';

                continue;
            }
            array_push($data['records'], ...$rows->all());
        }

        return $data;
    }
}
