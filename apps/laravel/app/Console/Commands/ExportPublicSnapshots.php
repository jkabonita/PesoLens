<?php

namespace App\Console\Commands;

use App\Http\Controllers\ExportController;
use App\Http\Controllers\MoneyExportController;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExportPublicSnapshots extends Command
{
    protected $signature = 'pesolens:export';

    protected $description = 'Export only published public records, source health and CSVs for version control';

    public function handle(): int
    {
        $withoutId = fn ($row) => array_diff_key((array) $row, ['id' => true]);
        $research = [
            'compiled_as_of' => DB::table('dataset_versions')->max('compiled_as_of'),
            'rates' => DB::table('wage_rates')->orderBy('region')->orderBy('category')->orderBy('effective_date')->get()->map($withoutId)->all(),
            'thresholds' => DB::table('thresholds')->orderBy('region')->orderBy('year')->orderBy('kind')->get()->map($withoutId)->all(),
            'cpi' => DB::table('cpi_observations')->orderBy('region')->orderBy('component')->orderBy('period')->get()->map($withoutId)->all(),
        ];
        $records = DB::table('money_records')->orderBy('kind')->orderBy('record_key')->orderByDesc('period')->get()->map(function ($row) {
            return array_merge(json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR),
                ['checked_at' => Carbon::parse($row->checked_at, 'UTC')->toIso8601String()]);
        })->all();
        $sources = DB::table('money_sources')->orderBy('cadence')->orderBy('name')->get()->map(function ($row) {
            $source = (array) $row;
            foreach (['checked_at', 'next_check_at'] as $field) {
                $source[$field] = Carbon::parse($source[$field], 'UTC')->toIso8601String();
            }

            return $source;
        })->all();
        if (empty($research['rates']) || empty($records) || empty($sources)) {
            $this->error('Refusing to export an empty public dataset.');

            return self::FAILURE;
        }
        $directory = base_path('../../outputs/pesolens-2026-12-12');
        $write = function ($path, $data) {
            file_put_contents($path.'.tmp', $data);
            rename($path.'.tmp', $path);
        };
        $encode = fn ($data) => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $write(database_path('data/research.json'), $encode($research));
        $write($directory.'/money-data.json', $encode(['brand' => 'PesoLens', 'compiled_on' => now('Asia/Manila')->toDateString(),
            'records' => $records, 'sources' => $sources, 'limitations' => ['Source failures retain the last verified values and remain visible in source health.', 'Wage candidates require review before publication.']]));
        foreach (['PesoLens_Money_Data.csv' => (new MoneyExportController)(),
            'PesoLens_Regional_Data.csv' => (new ExportController)(Request::create('/exports/regional-data.csv'))] as $name => $response) {
            ob_start();
            $response->sendContent();
            $write($directory.'/'.$name, ob_get_clean());
        }
        $this->info(count($records).' public money records and published research exported.');

        return self::SUCCESS;
    }
}
