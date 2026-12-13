<?php

namespace App\Console\Commands;

use App\Services\SectionContext;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportMoneySnapshot extends Command
{
    protected $signature = 'pesolens:import {path? : Public JSON snapshot, for offline initial setup}';

    protected $description = 'Load the packaged public money snapshot without contacting sources';

    public function handle(): int
    {
        $path = $this->argument('path') ?: base_path('../../outputs/pesolens-2026-12-12/money-data.json');
        if (! is_file($path)) {
            $this->warn('No packaged money snapshot found. Run pesolens:refresh and pesolens:refresh --fx.');

            return self::SUCCESS;
        }
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        Validator::make($data, ['records' => 'required|array', 'records.*.kind' => 'required|in:fx,economy,budget,bank_transfer,bank_savings,bank_fee,institution,fuel,fuel_news,news,document,tax_rule,crypto,crypto_history,source_context',
            'records.*.key' => 'required|string', 'records.*.title' => 'required|string', 'records.*.source_url' => 'required|url:https',
            'records.*.source_name' => 'required|string', 'records.*.checked_at' => 'required|date', 'sources' => 'required|array'])->validate();
        foreach ($data['records'] as $record) {
            if ($record['kind'] === 'source_context') {
                SectionContext::validateRecord($record);
            }
        }
        DB::transaction(function () use ($data) {
            $records = [];
            foreach ($data['records'] as $r) {
                $fingerprint = hash('sha256', json_encode([$r['kind'], $r['key'], $r['period'] ?? '', $r['source_name']]));
                $records[] = ['fingerprint' => $fingerprint, 'kind' => $r['kind'], 'record_key' => $r['key'],
                    'period' => $r['period'] ?? '', 'title' => $r['title'], 'source_url' => $r['source_url'], 'source_name' => $r['source_name'],
                    'payload' => json_encode($r), 'checked_at' => Carbon::parse($r['checked_at'], 'UTC')->utc()];
            }
            foreach (array_chunk($records, 100) as $rows) {
                DB::table('money_records')->insertOrIgnore($rows);
            }
            foreach ($data['sources'] as $r) {
                DB::table('money_sources')->insertOrIgnore(['fingerprint' => SectionContext::sourceKey($r['url'], $r['name']), 'name' => $r['name'], 'url' => $r['url'],
                    'cadence' => $r['cadence'], 'status' => $r['status'], 'message' => $r['message'] ?? null, 'sha256' => $r['sha256'] ?? null,
                    'checked_at' => Carbon::parse($r['checked_at'], 'UTC')->utc(), 'next_check_at' => Carbon::parse($r['next_check_at'], 'UTC')->utc()]);
            }
        });
        $this->info('Packaged public snapshot imported; dates retain their original source checks.');

        return self::SUCCESS;
    }
}
