<?php

namespace App\Http\Controllers;

use App\Services\Affordability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Affordability $calculator)
    {
        $version = DB::table('dataset_versions')->first();
        abort_unless($version, 503, 'Regional wage information is temporarily unavailable. Please try again later.');
        $regions = DB::table('wage_rates')->distinct()->pluck('region')->all();
        $regionNames = ['NCR' => 'Metro Manila', 'CAR' => 'Cordillera', 'I' => 'Ilocos Region', 'II' => 'Cagayan Valley', 'III' => 'Central Luzon', 'IV-A' => 'CALABARZON', 'IV-B' => 'MIMAROPA', 'V' => 'Bicol Region', 'VI' => 'Western Visayas', 'NIR' => 'Negros Island', 'VII' => 'Central Visayas', 'VIII' => 'Eastern Visayas', 'IX' => 'Zamboanga Peninsula', 'X' => 'Northern Mindanao', 'XI' => 'Davao Region', 'XII' => 'SOCCSKSARGEN', 'CARAGA' => 'Caraga', 'BARMM' => 'Bangsamoro'];
        $regions = array_values(array_filter(array_keys($regionNames), fn ($r) => in_array($r, $regions)));
        $years = DB::table('thresholds')->distinct()->orderBy('year')->pluck('year')->map(fn ($y) => (int) $y)->all();
        $input = validator($request->query(), [
            'region' => ['sometimes', Rule::in($regions)],
            'as_of' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:'.$version->compiled_as_of, 'before_or_equal:'.now()->addYears(2)->endOfYear()->toDateString()],
            'household' => 'sometimes|integer|min:1|max:20', 'earners' => 'sometimes|integer|min:1|max:20', 'paid_days' => 'sometimes|integer|min:1|max:31',
            'threshold_year' => ['sometimes', 'integer', Rule::in($years)],
        ])->validate();
        $region = $input['region'] ?? 'I';
        $asOf = $input['as_of'] ?? max(now()->toDateString(), $version->compiled_as_of);
        $household = (int) ($input['household'] ?? 5);
        $earners = (int) ($input['earners'] ?? 1);
        $paidDays = (int) ($input['paid_days'] ?? 26);
        $year = (int) ($input['threshold_year'] ?? max($years));
        $thresholds = DB::table('thresholds')->where('region', $region)->where('year', $year)->get()->keyBy('kind');
        $effective = fn ($query) => $query->where('effective_date', '<=', $asOf)->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $asOf));
        $rates = $effective(DB::table('wage_rates')->where('region', $region))->orderBy('id')->get()->map(function ($rate) use ($calculator, $thresholds, $household, $earners, $paidDays) {
            $food = $thresholds->get('food')?->annual_per_capita_php;
            $poverty = $thresholds->get('poverty')?->annual_per_capita_php;
            $rate->calculation = ($food && $poverty) ? $calculator->calculate((float) $rate->daily_min_php, (float) $food, (float) $poverty, $household, $earners, $paidDays) : null;
            $rate->calculation_basis = 'Lower endpoint of category range; confirm locality and coverage in the order.';

            return $rate;
        });
        $cpi = DB::table('cpi_observations')->where('region', $region)->where('period', '<=', min($asOf, now()->toDateString()))->where('component', '0 - ALL ITEMS')->whereNotNull('value')->orderBy('period')->get(['period', 'value', 'source_url']);
        $latest = $cpi->last();
        $previous = $latest ? DB::table('cpi_observations')->where('region', $region)->where('component', '0 - ALL ITEMS')->where('period', Carbon::parse($latest->period)->subYear()->toDateString())->value('value') : null;
        $inflation = $latest && $previous ? ((float) $latest->value / (float) $previous - 1) * 100 : null;
        $foodCpi = DB::table('cpi_observations')->where('region', $region)->where('component', '01.1 - FOOD')->where('period', '<=', min($asOf, now()->toDateString()))->whereNotNull('value')->orderBy('period')->get();
        $baseline = $foodCpi->filter(fn ($r) => substr($r->period, 0, 4) === (string) $year);
        $estimate = null;
        if ($baseline->count() === 12 && $foodCpi->last() && $thresholds->get('food')?->annual_per_capita_php) {
            $factor = (float) $foodCpi->last()->value / $baseline->avg('value');
            $estimate = ['month' => $foodCpi->last()->period, 'baseline_year' => $year, 'factor' => $factor, 'monthly_food_php' => round((float) $thresholds['food']->annual_per_capita_php / 12 * $household * $factor, 2),
                'food_workdays' => $rates->first() ? round((float) $thresholds['food']->annual_per_capita_php / 12 * $household * $factor / ((float) $rates->first()->daily_min_php * $earners), 2) : null];
        }
        $comparison = collect($regions)->map(function ($code) use ($effective, $year, $household, $earners, $regionNames) {
            $group = $effective(DB::table('wage_rates')->where('region', $code))->get();
            $food = DB::table('thresholds')->where('region', $code)->where('year', $year)->where('kind', 'food')->value('annual_per_capita_php');
            $low = $group->min('daily_min_php');
            $high = $group->max('daily_max_php');

            return ['region' => $code, 'name' => $regionNames[$code], 'low' => $low, 'high' => $high, 'food_days' => $food && $low ? round((float) $food / 12 * $household / ((float) $low * $earners), 1) : null,
                'categories' => $group->count(), 'source_url' => $group->first()?->source_url];
        });
        $history = DB::table('research_observations')->where('kind', 'history')->where('region', $region)->orderBy('period')->get()->map(fn ($r) => json_decode($r->payload))->values();
        $rice = DB::table('research_observations')->where('kind', 'rice')->where('region', $region)->where('period', '<=', min($asOf, now()->toDateString()))->orderBy('period')->get()->map(fn ($r) => json_decode($r->payload))->groupBy('Commodity')->map(fn ($rows) => $rows->last())->values();
        $updates = DB::table('update_runs')->where('status', '!=', 'fixture')->orderByDesc('id')->limit(5)->get(['id', 'status', 'started_at', 'finished_at', 'sources_ok', 'sources_failed', 'observations_updated', 'llm_status', 'summary']);
        $lastUpdate = $updates->first();
        $payload = [
            'region' => $region, 'regionNames' => $regionNames, 'regions' => $regions, 'as_of' => $asOf, 'years' => $years, 'dataset' => $version,
            'assumptions' => ['household' => $household, 'earners' => $earners, 'paid_days' => $paidDays, 'threshold_year' => $year],
            'rates' => $rates, 'scheduled' => DB::table('wage_rates')->where('region', $region)->where('effective_date', '>', $asOf)->orderBy('effective_date')->get(),
            'thresholds' => $thresholds->values(), 'cpi' => $cpi, 'foodCpi' => $foodCpi, 'inflation' => $inflation, 'estimate' => $estimate,
            'comparison' => $comparison, 'history' => $history, 'rice' => $rice, 'updates' => $updates,
            'sourceChecks' => $lastUpdate ? DB::table('source_checks')->where('update_run_id', $lastUpdate->id)->get() : collect(),
            'pendingChanges' => DB::table('wage_candidates')->where('status', 'pending')->count(),
            'llm' => ['provider' => config('sahodcheck.llm_provider'), 'configured' => (bool) (config('sahodcheck.llm_provider') === 'groq' ? config('sahodcheck.groq_key') : config('sahodcheck.grok_key')), 'enabled' => config('sahodcheck.grok_enabled')],
            'nextUpdate' => Carbon::now('Asia/Manila')->next(Carbon::TUESDAY)->setTime(8, 0)->toIso8601String(),
            'limitations' => [
                'The wage reference snapshot was compiled December 12, 2026. Weekly checks refresh official statistics and flag changed wage text for review. Known future tranches assume no intervening order.',
                'Thresholds are minimum-needs benchmarks, not comfortable living wages. The observed mode uses the selected year; the CPI-adjusted amount is an estimate, not an official current basket price.',
                'The supplied threshold series contains 2018, 2021 and 2023. A newer 2025 report was discovered but is not included until its official tables can be retrieved and mapped.',
                'Historical values are non-agriculture summary ranges, not one matched worker category. Regional comparisons below use the lowest covered category, not an average or like-for-like worker ranking.',
                'NIR wage coverage differs by province. CALABARZON includes locality-dependent ranges. Check linked orders. CPI levels cannot rank absolute regional costs.',
            ],
        ];

        return $request->is('api/*') ? response()->json($payload) : view('dashboard', $payload);
    }
}
