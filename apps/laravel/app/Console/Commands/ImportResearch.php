<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportResearch extends Command
{
    protected $signature = 'sahod:import {path? : Prepared research JSON; defaults to bundled snapshot}';

    protected $description = 'Atomically replace the local research snapshot (not a production publication workflow)';

    public function handle(): int
    {
        $path = $this->argument('path') ?: database_path('data/research.json');
        $raw = file_get_contents($path);
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        Validator::make($data, [
            'compiled_as_of' => 'required|date_format:Y-m-d',
            'rates' => 'required|array|min:1',
            'rates.*.region' => 'required|string',
            'rates.*.wage_order' => 'required|string',
            'rates.*.category' => 'required|string',
            'rates.*.effective_date' => 'required|date_format:Y-m-d',
            'rates.*.end_date' => 'nullable|date_format:Y-m-d',
            'rates.*.daily_min_php' => 'required|numeric|gt:0',
            'rates.*.daily_max_php' => 'required|numeric|gte:rates.*.daily_min_php',
            'thresholds' => 'required|array|min:1',
            'thresholds.*.region' => 'required|string',
            'thresholds.*.kind' => 'required|in:food,poverty',
            'thresholds.*.year' => 'required|integer|min:1989|max:2100',
            'thresholds.*.annual_per_capita_php' => 'nullable|numeric|gt:0',
            'thresholds.*.source_label' => 'required|string',
            'thresholds.*.source_url' => 'required|url',
            'cpi' => 'required|array',
            'cpi.*.region' => 'required|string',
            'cpi.*.component' => 'required|string',
            'cpi.*.period' => 'required|date_format:Y-m-d',
            'cpi.*.value' => 'nullable|numeric|gt:0',
            'cpi.*.source_url' => 'required|url',
            'rates.*.source_url' => 'required|url',
        ])->validate();
        DB::transaction(function () use ($data, $raw) {
            DB::table('wage_rates')->delete();
            DB::table('thresholds')->delete();
            DB::table('cpi_observations')->delete();
            foreach ($data['rates'] as $rate) {
                DB::table('wage_rates')->insert(array_intersect_key($rate, array_flip([
                    'region', 'wage_order', 'category', 'effective_date', 'end_date',
                    'daily_min_php', 'daily_max_php', 'note', 'source_url',
                ])));
            }
            foreach (array_chunk($data['thresholds'], 50) as $rows) {
                DB::table('thresholds')->insert($rows);
            }
            foreach (array_chunk($data['cpi'], 50) as $rows) {
                DB::table('cpi_observations')->insert($rows);
            }
            DB::table('dataset_versions')->delete();
            DB::table('dataset_versions')->insert([
                'sha256' => hash('sha256', $raw), 'compiled_as_of' => $data['compiled_as_of'], 'imported_at' => now(),
            ]);
        });
        $this->info('Imported '.count($data['rates']).' rates, '.count($data['thresholds']).' thresholds and '.count($data['cpi']).' CPI observations.');

        return self::SUCCESS;
    }
}
