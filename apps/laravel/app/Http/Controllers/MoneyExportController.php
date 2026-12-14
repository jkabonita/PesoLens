<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

class MoneyExportController extends Controller
{
    public function __invoke()
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Kind', 'Title', 'Period', 'Value', 'Unit', 'Annual rate %', 'Rate type', 'Fee PHP', 'Free transfers', 'Budget stage', 'Conditions / basis', 'Source', 'Source URL', 'Checked UTC', 'Change minimum', 'Change maximum'], escape: '');
            foreach (DB::table('money_records')->orderBy('kind')->orderByDesc('period')->cursor() as $record) {
                $r = json_decode($record->payload, true);
                $row = [$record->kind, $record->title, $record->period, $r['value'] ?? '', $r['unit'] ?? '', $r['rate_percent'] ?? '', $r['rate_type'] ?? '', $r['fee_php'] ?? '', $r['unlimited_free'] ?? false ? 'unlimited' : ($r['free_transfers'] ?? ''), $r['stage'] ?? '', $r['conditions'] ?? $r['basis'] ?? '', $record->source_name, $record->source_url, $record->checked_at, $r['value_min'] ?? '', $r['value_max'] ?? ''];
                fputcsv($stream, array_map(fn ($value) => is_string($value) && preg_match('/^[=+@\t\r]/', $value) ? "'".$value : $value, $row), escape: '');
            }
            fclose($stream);
        }, 'PesoLens-money-data-'.now('Asia/Manila')->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
