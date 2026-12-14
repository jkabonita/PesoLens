<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RefreshSources extends Command
{
    protected $signature = 'sahod:refresh {--fixtures= : Offline fixture directory; never publishes} {--force : Run the official-source check even when the weekly interval has not elapsed}';

    protected $description = 'Fetch official sources, update validated statistics and stage wage changes';

    public function handle(): int
    {
        $lock = Cache::lock('sahod-refresh', 1200);
        if (! $lock->get()) {
            $this->warn('An update is already running.');

            return self::SUCCESS;
        }
        if (! $this->option('fixtures') && ! $this->option('force') && DB::table('update_runs')->whereIn('status', ['success', 'partial'])->where('started_at', '>', now()->subDays(7))->exists()) {
            $lock->release();
            $this->info('Weekly wage/statistics check is not due. Retained the last verified data.');

            return self::SUCCESS;
        }
        $id = DB::table('update_runs')->insertGetId(['status' => 'running', 'started_at' => now(), 'llm_status' => 'starting']);
        $directory = storage_path('app/private/updates/'.$id);
        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }
        try {
            $command = [config('sahodcheck.python'), config('sahodcheck.scraper'), '--output', $directory];
            if ($this->option('fixtures')) {
                array_push($command, '--fixtures', $this->option('fixtures'));
            }
            $result = Process::timeout(900)->env(array_merge(config('sahodcheck.crawl4ai'), [
                'GROK_ENABLED' => config('sahodcheck.grok_enabled') ? 'true' : 'false',
                'LLM_PROVIDER' => config('sahodcheck.llm_provider'),
                'GROQ_API_KEY' => config('sahodcheck.groq_key'), 'GROQ_MODEL' => config('sahodcheck.groq_model'),
                'GROK_API_KEY' => config('sahodcheck.grok_key'), 'GROK_MODEL' => config('sahodcheck.grok_model'),
                'GROK_MAX_CALLS_PER_RUN' => (string) config('sahodcheck.grok_max_calls'),
                'PYTHONUTF8' => '1',
            ]))->run($command);
            if (! $result->successful()) {
                throw new \RuntimeException('Python update failed. Check Python installation and requirements; source data retained.');
            }
            $data = json_decode(file_get_contents($directory.'/result.json'), true, 512, JSON_THROW_ON_ERROR);
            $regions = DB::table('wage_rates')->distinct()->pluck('region')->all();
            Validator::make($data, [
                'checks' => 'required|array', 'checks.*.name' => 'required|string', 'checks.*.url' => 'required|url',
                'checks.*.status' => 'required|in:ok,changed,failed', 'cpi' => 'present|array', 'thresholds' => 'present|array',
                'cpi.*.region' => ['required', Rule::in($regions)], 'cpi.*.period' => 'required|date_format:Y-m-d',
                'cpi.*.component' => 'required|in:0 - ALL ITEMS,01.1 - FOOD', 'cpi.*.value' => 'nullable|numeric|gt:0|lt:1000000',
                'cpi.*.source_url' => 'required|url', 'thresholds.*.region' => ['required', Rule::in($regions)],
                'thresholds.*.kind' => 'required|in:food,poverty', 'thresholds.*.year' => 'required|integer|min:1989|max:2100',
                'thresholds.*.annual_per_capita_php' => 'nullable|numeric|gt:0|lt:1000000',
                'thresholds.*.source_label' => 'required|string', 'thresholds.*.source_url' => 'required|url',
            ])->validate();
            $count = 0;
            DB::transaction(function () use ($data, $id, &$count) {
                foreach ($data['checks'] as $check) {
                    DB::table('source_checks')->insert([
                        'update_run_id' => $id, 'name' => $check['name'], 'url' => $check['url'], 'status' => $check['status'],
                        'sha256' => $check['sha256'] ?? null, 'message' => $check['message'] ?? null,
                    ]);
                }
                if (! empty($data['fixture_replay'])) {
                    return;
                }
                $cpi = [];
                foreach ($data['cpi'] as $row) {
                    if ($row['value'] === null) {
                        continue;
                    } // never erase an observed value on a transient missing response
                    $cpi[json_encode([$row['region'], $row['component'], $row['period']])] = $row;
                    $count++;
                }
                foreach (array_chunk(array_values($cpi), 100) as $rows) {
                    DB::table('cpi_observations')->upsert($rows, ['region', 'component', 'period'], ['value', 'source_url']);
                }
                $thresholds = [];
                foreach ($data['thresholds'] as $row) {
                    if ($row['annual_per_capita_php'] === null) {
                        continue;
                    }
                    $thresholds[json_encode([$row['region'], $row['year'], $row['kind']])] = $row;
                    $count++;
                }
                foreach (array_chunk(array_values($thresholds), 100) as $rows) {
                    DB::table('thresholds')->upsert($rows, ['region', 'year', 'kind'], ['annual_per_capita_php', 'source_label', 'source_url']);
                }
                $rice = [];
                foreach ($data['rice'] ?? [] as $row) {
                    if (! $row['value']) {
                        continue;
                    }
                    $payload = ['Commodity' => $row['commodity'], 'value' => $row['value'], 'source_url' => $row['source_url'], 'period_date' => $row['period']];
                    $fingerprint = hash('sha256', json_encode([$row['region'], $row['commodity'], $row['period']]));
                    $rice[$fingerprint] = [
                        'fingerprint' => $fingerprint,
                        'kind' => 'rice', 'region' => $row['region'], 'period' => $row['period'], 'payload' => json_encode($payload),
                    ];
                    $count++;
                }
                foreach (array_chunk(array_values($rice), 100) as $rows) {
                    DB::table('research_observations')->upsert($rows, ['fingerprint'], ['kind', 'region', 'period', 'payload']);
                }
                foreach ($data['wages'] ?? [] as $row) {
                    DB::table('wage_candidates')->updateOrInsert(['fingerprint' => $row['fingerprint']], [
                        'update_run_id' => $id, 'region' => $row['region'], 'source_url' => $row['source_url'],
                        'payload' => json_encode($row), 'reason' => $row['reason'], 'created_at' => now(),
                    ]);
                }
            });
            $failed = count(array_filter($data['checks'], fn ($c) => $c['status'] === 'failed'));
            $changed = count($data['wages'] ?? []);
            $status = ! empty($data['fixture_replay']) ? 'fixture' : ($failed === count($data['checks']) ? 'failed' : ($failed || $changed ? 'partial' : 'success'));
            $summary = "$count statistical observations processed; $changed wage source changes pending review; $failed source failures.";
            DB::table('update_runs')->where('id', $id)->update([
                'status' => $status, 'finished_at' => now(), 'sources_ok' => count($data['checks']) - $failed, 'sources_failed' => $failed,
                'observations_updated' => $count, 'llm_status' => $data['llm_status'], 'summary' => $summary, 'artifact_path' => $directory.'/result.json',
            ]);
            $this->info($summary);

            return $status === 'failed' ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $e) {
            DB::table('update_runs')->where('id', $id)->update(['status' => 'failed', 'finished_at' => now(), 'summary' => 'Update failed validation or execution. Existing published data retained.']);
            $this->error('Update failed; published data retained. '.$e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
