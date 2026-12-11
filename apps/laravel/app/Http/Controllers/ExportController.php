<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExportController extends Controller
{
    public function __invoke(Request $request)
    {
        $input = $request->validate(['as_of' => 'sometimes|date_format:Y-m-d|after_or_equal:2026-12-12']);
        $date = $input['as_of'] ?? now()->toDateString();
        $rows = DB::table('wage_rates')->where('effective_date', '<=', $date)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $date))->orderBy('region')->get();

        return response()->streamDownload(function () use ($rows, $date) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Region', 'Category', 'Wage order', 'Effective date', 'Daily minimum PHP', 'Daily maximum PHP', 'As of', 'Source URL', 'Coverage note'], ',', '"', '');
            foreach ($rows as $r) {
                $cells = [$r->region, $r->category, $r->wage_order, $r->effective_date, $r->daily_min_php, $r->daily_max_php, $date, $r->source_url, $r->note];
                $safe = array_map(fn ($v) => preg_match('/^[=+@\-\t\r]/', (string) $v) ? "'".$v : $v, $cells);
                fputcsv($out, $safe, ',', '"', '');
            }
            fclose($out);
        }, 'SahodCheck-regional-wages-'.$date.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
