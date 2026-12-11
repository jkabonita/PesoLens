<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportExplorer extends Command
{
    protected $signature = 'sahod:explorer {path?}';

    protected $description = 'Load attributed historical summary and rice observations for exploration';

    public function handle(): int
    {
        $path = $this->argument('path') ?: base_path('../../outputs/sahodcheck-2026-12-12/dataset.json');
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data) {
            $regions = DB::table('wage_rates')->distinct()->pluck('region')->all();
            $labels = DB::table('thresholds')->where('kind', 'poverty')->pluck('source_label', 'region');
            $observations = [];
            foreach ($data['history'] as $row) {
                $region = $row['region_source'];
                if (! in_array($region, $regions)) {
                    continue;
                }
                $observations[hash('sha256', 'history'.$row['id'])] = [
                    'fingerprint' => hash('sha256', 'history'.$row['id']),
                    'kind' => 'history', 'region' => $region, 'period' => $row['effective_date'] ?? 'unresolved', 'payload' => json_encode($row),
                ];
            }
            foreach ($data['retail'] as $row) {
                if (! $row['value'] || ! $row['period_date'] || $row['period_date'] > now()->toDateString()) {
                    continue;
                }
                $region = $labels->search($row['Geolocation']);
                if (! $region && preg_match('/^\.\.(NCR|CAR|IV-A|XIII|XII|VIII|VII|III|II|IX|XI|VI|IV|I|V|X|BARMM) - /', $row['Geolocation'], $match)) {
                    $region = $match[1] === 'XIII' ? 'CARAGA' : $match[1];
                }
                if (! $region) {
                    continue;
                }
                $fingerprint = hash('sha256', json_encode([$region, $row['Commodity'], $row['period_date']]));
                $observations[$fingerprint] = [
                    'fingerprint' => $fingerprint,
                    'kind' => 'rice', 'region' => $region, 'period' => $row['period_date'], 'payload' => json_encode($row),
                ];
            }
            foreach (array_chunk(array_values($observations), 100) as $rows) {
                DB::table('research_observations')->upsert($rows, ['fingerprint'], ['kind', 'region', 'period', 'payload']);
            }
        });
        $this->info('Explorer observations loaded.');

        return self::SUCCESS;
    }
}
