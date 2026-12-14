<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Retrieve a small set of validated observations, then write answers from their typed fields. */
final class PublicAnswers
{
    private const SECTORS = [
        'education' => 'education|edukasyon|schools?|paaralan',
        'health' => 'health|healthcare|kalusugan',
        'public-works' => 'public works|infrastructure|imprastraktura',
        'agriculture' => 'agriculture|agrikultura|farming',
        'social-welfare' => 'social welfare',
        'transportation' => 'transportation|transport|transportasyon',
        'defense' => 'defen[cs]e|depensa',
        'interior-and-local-government' => 'interior and local government|dilg',
        'judiciary' => 'judiciary|courts',
        'labor-and-employment' => 'labou?r and employment',
    ];

    private const INDICATORS = [
        'inflation' => 'inflation|implasyon|inflasyon|pagtaas ng presyo|cpi',
        'unemployment' => 'unemployment|jobless|walang trabaho',
        'policy-rate' => 'policy rate|rrp|reverse repurchase',
        'international-reserves' => 'international reserves|gir|foreign reserves',
        'gdp-growth' => 'gdp|gross domestic product',
        'gasoline' => 'gasoline|gasolina|petrol', 'diesel' => 'diesel', 'kerosene' => 'kerosene|gaas',
    ];

    public function answer(string $question): array
    {
        $q = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($question)));
        preg_match_all('/\b(?:19|20)\d{2}\b/', $q, $years);
        $years = array_unique($years[0]);
        $missing = ['message' => 'No matching figure in the saved records. Try a sector, a currency code or an economic indicator.', 'answers' => []];
        if (preg_match('/\b(spent|actual spending|actual expenditures?|disbursed|disbursements?|ginastos|released|releases)\b/', $q)) {
            return ['message' => 'These budget documents cover planned allocations. PesoLens has no verified disbursement figures for that question.', 'answers' => []];
        }
        if (preg_match('/\b(forecast|prediction|predict|tomorrow|bukas|senate|house approved|bicam|committee)\b/', $q)) {
            return $missing;
        }
        $matches = [];
        foreach (self::SECTORS + self::INDICATORS as $key => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/', $q, $hit, PREG_OFFSET_CAPTURE)) {
                $matches[$key] = $hit[0][1];
            }
        }
        asort($matches);
        $keys = array_keys($matches);
        $sectors = array_keys(self::SECTORS);
        $targets = array_intersect($keys, $sectors);
        $budget = $targets || preg_match('/\b(budget|badyet|pondo|funds|appropriations?|gaa|nep)\b/', $q);
        $proposal = preg_match('/\b(proposal|proposed|panukala|nep)\b/', $q);
        $enacted = preg_match('/\b(enacted|signed|gaa|approved)\b/', $q);
        $codes = preg_split('/ +/', strtoupper($q));
        if (preg_match('/\b(us dollars?|dolyar|dollars?)\b/', $q)) {
            $codes[] = 'USD';
        }
        $codes = array_values(array_filter($codes, fn ($c) => strlen($c) === 3 && $c !== 'PHP'));
        if (! $budget && ! $keys && ! $codes) {
            return $missing;
        }
        $query = DB::table('money_records')->where(function ($where) use ($keys, $budget, $codes) {
            if ($budget) {
                $where->orWhere('kind', 'budget');
            }
            if ($keys) {
                $where->orWhere(fn ($sub) => $sub->whereIn('kind', ['economy', 'fuel'])->whereIn('record_key', $keys));
            }
            if ($codes) {
                $where->orWhere(fn ($sub) => $sub->where('kind', 'fx')->whereIn('record_key', $codes));
            }
        });
        if ($years) {
            $query->where(function ($where) use ($years) {
                foreach ($years as $year) {
                    $where->orWhere('period', 'like', $year.'%');
                }
            });
        }
        // Rank before decoding JSON, so a long daily history cannot crowd out another series.
        $partition = count($years) > 1 ? 'kind,record_key,substr(period,1,4)' : 'kind,record_key';
        $ranked = $query->select(['payload', 'source_url', 'source_name', 'checked_at', 'period'])
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY $partition ORDER BY period DESC, checked_at DESC, id DESC) as position");
        $rows = DB::query()->fromSub($ranked, 'observations')->where('position', 1)->orderByDesc('period')->limit(80)->get()
            ->map(function ($row) {
                $data = json_decode($row->payload, true);

                return [...$data, 'source_url' => $row->source_url, 'source_name' => $row->source_name, 'checked_at' => $row->checked_at];
            })->filter(fn ($row) => ($row['kind'] === 'fuel' ? FuelChange::valid($row) : (isset($row['value'], $row['period']) && is_numeric($row['value']))) && str_starts_with($row['source_url'], 'https://'));
        $totals = $rows->where('kind', 'budget')->filter(fn ($r) => str_ends_with($r['key'], '-total'))->unique('key')->keyBy('key');
        $records = $rows->filter(function ($row) use ($targets, $proposal, $enacted) {
            if ($row['kind'] !== 'budget') {
                return true;
            }
            if (($proposal && ! $enacted && $row['stage'] !== 'proposal') || ($enacted && ! $proposal && $row['stage'] !== 'enacted')) {
                return false;
            }
            $part = preg_replace('/^\d{4}-[a-z]+-/', '', $row['key']);

            return $targets ? in_array($part, $targets, true) : $part === 'total';
        })->unique(fn ($row) => $row['key'].(count($years) > 1 ? substr($row['period'], 0, 4) : ''))
            ->sortBy(function ($row) use ($matches) {
                $key = preg_replace('/^\d{4}-[a-z]+-/', '', $row['key']);

                return $matches[$key] ?? (($row['stage'] ?? '') === 'enacted' ? 200 : 201);
            })->take(4);
        if ($records->isEmpty()) {
            return $missing;
        }
        $statuses = DB::table('money_sources')->whereIn('name', $records->pluck('source_name'))->pluck('status', 'name');
        $answers = [];
        foreach ($records as $row) {
            $value = $row['value'] ?? null;
            $period = $row['period'];
            $title = $row['title'];
            if ($row['kind'] === 'budget') {
                $stage = $row['stage'] === 'enacted' ? 'Enacted budget' : 'Executive proposal';
                $title = str_ends_with($row['key'], '-total') ? $stage : $title.' · '.$stage;
                $title .= ' · FY '.$period;
                $text = $value >= 1e12 ? '₱'.number_format($value / 1e12, 3).' trillion' : '₱'.number_format($value / 1e9, 1).' billion';
                $total = $totals->get($period.'-'.$row['stage'].'-total');
                if (! str_ends_with($row['key'], '-total') && ($total['value'] ?? 0) > 0 && $total['source_url'] === $row['source_url']) {
                    $text .= ' ('.number_format(100 * $value / $total['value'], 1).'% of the national total)';
                }
                $text .= $row['stage'] === 'enacted' ? '. This is an allocation. Actual spending can differ.' : '. This proposal may change before enactment.';
                $path = '/budgets';
            } elseif ($row['kind'] === 'fx') {
                $title = '1 '.$row['key'].' = ₱'.rtrim(rtrim(number_format($value, 6), '0'), '.');
                $text = 'BSP reference rate for '.$period.' before spreads and transfer fees.';
                $path = '/exchange';
            } elseif ($row['kind'] === 'fuel') {
                $title .= ' · '.$period;
                $text = 'DOE reported a change of '.FuelChange::label($row).' per liter. '.($row['conditions'] ?? 'Station prices vary.');
                $path = '/fuel';
            } else {
                $title .= ' · '.$period;
                $text = $value.(str_starts_with($row['unit'], '%') ? '' : ' ').$row['unit'].'. '.($row['basis'] ?? '');
                $path = '/economy';
            }
            $checked = Carbon::parse($row['checked_at'], 'UTC')->timezone('Asia/Manila');
            $old = $checked->lt(now()->subDays($row['kind'] === 'fx' ? 2 : 8)) || $statuses->get($row['source_name']) !== 'ok';
            $answers[] = ['title' => $title, 'text' => $text, 'source' => urldecode($row['source_name']), 'url' => $row['source_url'], 'path' => $path,
                'check' => ($old ? 'Saved record · check source for updates · ' : 'Checked ').$checked->format('M j, Y')];
        }

        return ['message' => 'Matching published figures', 'answers' => $answers];
    }
}
