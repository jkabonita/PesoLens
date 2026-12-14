<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Use the same published categories and exclusive end dates as the wage dashboard. */
final class RegionalAnswers
{
    public function lookup(string $q, array $years, ?string $prefix): ?array
    {
        $wage = preg_match('/\b(wages?|sahod|sweldo|minimum pay|minimum salary)\b/', $q);
        $threshold = preg_match('/\b(food threshold|poverty|poverty line|food budget per capita)\b/', $q);
        $cpi = preg_match('/\b(cpi|consumer price index)\b/', $q);
        $inflation = preg_match('/\b(inflation|implasyon|inflasyon)\b/', $q);
        if (! $wage && ! $threshold && ! $cpi && ! $inflation) {
            return null;
        }
        $regions = [];
        foreach (PhilippineRegion::NAMES as $code => $name) {
            $slug = str_replace('-', ' ', strtolower($code));
            $label = preg_match('/^[ivx]+$/', $slug) ? 'region '.$slug : $slug;
            if (preg_match('/\b('.$label.'|'.strtolower($name).')\b/', $q)) {
                $regions[] = $code;
            }
        }
        foreach (['manila' => 'NCR', 'national capital region' => 'NCR', 'cebu' => 'VII', 'davao' => 'XI', 'bicol' => 'V', 'ilocos' => 'I'] as $name => $code) {
            if (preg_match('/\b'.$name.'\b/', $q) && ! in_array($code, $regions, true)) {
                $regions[] = $code;
            }
        }
        if (! $regions) {
            if (! $wage && ! $threshold && ! $cpi && ! str_contains($q, 'food')) {
                return null;
            }

            return ['message' => 'Include a region, for example “NCR minimum wage”, “NCR CPI” or “Cebu food threshold”.', 'answers' => []];
        }
        $today = now('Asia/Manila')->toDateString();
        $answers = [];
        foreach (array_slice($regions, 0, 4) as $region) {
            if ($wage) {
                if (($years && $years !== [substr($today, 0, 4)]) || ($prefix && ! str_starts_with($today, $prefix))) {
                    return ['message' => 'Ask shows currently effective wage categories. See Wages & living for past orders and scheduled changes.', 'answers' => []];
                }
                $rates = DB::table('wage_rates')->where('region', $region)->where('effective_date', '<=', $today)
                    ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>', $today))
                    ->orderBy('id')->get();
                foreach ($rates->groupBy('source_url') as $url => $group) {
                    $text = $group->map(function ($rate) {
                        $amount = '₱'.number_format($rate->daily_min_php, 2);
                        if ($rate->daily_max_php > $rate->daily_min_php) {
                            $amount .= '–₱'.number_format($rate->daily_max_php, 2);
                        }

                        return $rate->category.' '.$amount.' ('.$rate->wage_order.', effective '.$rate->effective_date.')';
                    })->implode('. ');
                    $answers[] = $this->card($region, $region.' daily minimum wage · '.$today, $text.'.', 'NWPC '.$region, $url);
                }
            } elseif ($threshold) {
                $kind = str_contains($q, 'poverty') ? 'poverty' : 'food';
                $row = DB::table('thresholds')->where('region', $region)->where('kind', $kind)->whereNotNull('annual_per_capita_php')
                    ->when($years, fn ($query) => $query->whereIn('year', $years))->orderByDesc('year')->first();
                if ($row) {
                    $answers[] = $this->card($region, $region.' '.$kind.' threshold · '.$row->year, '₱'.number_format($row->annual_per_capita_php, 2).' per person per year. Observed benchmark for '.$row->year.'.', 'PSA '.$kind, $row->source_url);
                }
            } else {
                $food = str_contains($q, 'food');
                $series = DB::table('cpi_observations')->where('region', $region)->where('component', $food ? '01.1 - FOOD' : '0 - ALL ITEMS')
                    ->where('period', '<=', $today)->whereNotNull('value');
                $row = (clone $series)->when($years, fn ($query) => $query->whereIn(DB::raw('substr(cast(period as text),1,4)'), $years))
                    ->when($prefix, fn ($query) => $query->whereRaw('cast(period as text) like ?', [$prefix.'%']))->orderByDesc('period')->first();
                if ($row) {
                    $period = Carbon::parse($row->period);
                    $title = $region.($food ? ' food' : ' all-items').($inflation ? ' inflation' : ' CPI').' · '.$period->format('F Y');
                    $text = $row->value.' index points (2018 = 100).';
                    if ($inflation) {
                        $prior = $series->where('period', $period->subYear()->toDateString())->value('value');
                        if (! $prior || $prior <= 0) {
                            continue;
                        }
                        $text = number_format(100 * ($row->value / $prior - 1), 2).'% year on year, calculated from PSA regional CPI observations.';
                    }
                    $answers[] = $this->card($region, $title, $text, 'PSA cpi', $row->source_url);
                }
            }
        }

        return ['message' => 'No published observation matches that region and period.', 'answers' => array_slice(array_values(array_filter($answers, fn ($answer) => str_starts_with($answer['url'], 'https://'))), 0, 4)];
    }

    private function card(string $region, string $title, string $text, string $source, string $url): array
    {
        $last = DB::table('source_checks')->join('update_runs', 'update_runs.id', '=', 'source_checks.update_run_id')
            ->where('name', $source)->whereIn('update_runs.status', ['success', 'partial', 'failed'])->whereNotNull('finished_at')
            ->orderByDesc('finished_at')->first(['source_checks.status', 'finished_at']);
        $stale = ! $last || $last->status !== 'ok' || Carbon::parse($last->finished_at)->lt(now()->subDays(8));
        $check = $last ? 'Source check '.$last->finished_at.' PHT' : 'Saved regional dataset';

        return ['title' => $title, 'text' => $text, 'source' => $source, 'url' => $url, 'path' => '/wages?region='.$region,
            'stale' => $stale, 'check' => $stale ? $check.' · verify the published source' : $check];
    }
}
