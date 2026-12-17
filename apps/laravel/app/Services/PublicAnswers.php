<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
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
        'inflation' => 'inflation|implasyon|inflasyon|pagtaas ng presyo',
        'unemployment' => 'unemployment|jobless|walang trabaho',
        'policy-rate' => 'policy rate|rrp|reverse repurchase',
        'international-reserves' => 'international reserves|gir|foreign reserves',
        'gdp-growth' => 'gdp|gross domestic product',
        'gasoline' => 'gasoline|gasolina|petrol', 'diesel' => 'diesel', 'kerosene' => 'kerosene|gaas',
        'bitcoin' => 'bitcoin|btc', 'ethereum' => 'ethereum|ether|eth', 'solana' => 'solana|sol',
        'tether' => 'tether|usdt', 'usd-coin' => 'usd coin|usdc',
    ];

    public function __construct(private AskSummary $summary, private RegionalAnswers $regional) {}

    public function answer(string $question): array
    {
        $q = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($question)));
        preg_match_all('/\b(?:19|20)\d{2}\b/', $q, $years);
        $years = array_values(array_unique($years[0]));
        $missing = ['message' => 'No matching public record. Try a budget sector, currency code, bank, coin or regional minimum wage.', 'answers' => []];
        if (preg_match('/\b(spent|actual spending|actual expenditures?|disbursed|disbursements?|ginastos|released|releases)\b/', $q)) {
            return ['message' => 'These budget documents cover planned allocations. PesoLens has no verified disbursement figures for that question.', 'answers' => []];
        }
        if (preg_match('/\b(forecasts?|predictions?|predict|tomorrow|bukas|senate|house approved|bicam|committee|next year|next month|should i (buy|sell|invest))\b/', $q)) {
            return $missing;
        }
        $period = $this->periodPrefix($q);
        if (preg_match('/\b(news|headlines?|balita)\b/', $q)) {
            $answers = $this->headlines($q, $years, $period);

            return $answers ? ['message' => 'Publisher headlines', 'answered_at' => now('Asia/Manila')->toIso8601String(), 'answers' => $answers] : $missing;
        }
        $regional = $this->regional->lookup($q, $years, $period);
        if ($regional !== null) {
            return $regional['answers'] ? $this->respond($q, $regional['answers']) : $regional;
        }
        if (preg_match('/\b(savings?|instapay|pesonet|fees?|transfers?|interest rate)\b/', $q) && ! str_contains($q, 'policy rate')) {
            $answers = $this->banks($q, $years, $period);

            return $answers ? $this->respond($q, $answers) : $missing;
        }
        $matches = [];
        foreach (self::SECTORS + self::INDICATORS as $key => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/', $q, $hit, PREG_OFFSET_CAPTURE)) {
                $matches[$key] = $hit[0][1];
            }
        }
        asort($matches);
        $keys = array_keys($matches);
        $overview = ! $keys && preg_match('/\b(money overview|economic overview|economy|pesolens overview|ekonomiya)\b/', $q);
        $overview = $overview || in_array($q, ['current data', 'latest data', 'overview'], true);
        if ($overview) {
            $keys = ['inflation', 'unemployment', 'gdp-growth'];
            $matches = array_flip($keys);
        }
        if (! $keys && preg_match('/\b(fuel|langis)\b/', $q)) {
            $keys = ['gasoline', 'diesel', 'kerosene'];
        }
        if (! $keys && preg_match('/\b(crypto|cryptocurrency)\b/', $q)) {
            $keys = ['bitcoin', 'ethereum', 'solana', 'tether'];
        }
        $sectors = array_keys(self::SECTORS);
        $targets = array_intersect($keys, $sectors);
        $budget = $targets || preg_match('/\b(budget|badyet|pondo|funds|appropriations?|gaa|nep)\b/', $q);
        $proposal = preg_match('/\b(proposal|proposed|panukala|nep)\b/', $q);
        $enacted = preg_match('/\b(enacted|signed|gaa|approved)\b/', $q);
        $knownCodes = DB::table('money_records')->where('kind', 'fx')->distinct()->pluck('record_key')
            ->map(fn ($code) => strtoupper($code))->all();
        $codes = array_values(array_intersect(preg_split('/ +/', strtoupper(str_replace('usd coin', '', $q))), $knownCodes));
        if ($overview) {
            $codes[] = 'USD';
        }
        foreach (['SGD' => 'singapore dollars?', 'AUD' => 'australian dollars?', 'CAD' => 'canadian dollars?', 'USD' => 'us dollars?|dolyar|dollars?', 'JPY' => 'yen', 'EUR' => 'euros?', 'GBP' => 'british pounds?', 'SAR' => 'saudi riyals?', 'HKD' => 'hong kong dollars?'] as $code => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/', $q)) {
                if (in_array($code, $knownCodes, true)) {
                    $codes[] = $code;
                }
                break;
            }
        }
        if (preg_match('/\b(?:dollar|peso to dollar)\b/', $q) && in_array('USD', $knownCodes, true)) {
            $codes[] = 'USD';
        }
        // A current peso-rate question without a named currency defaults to the USD reference rate.
        if (! $codes && preg_match('/\b(?:current|today|now|right now|latest|ngayon)\b/', $q)
            && preg_match('/\b(?:peso|php|rate|palitan|exchange|forex|fx)\b/', $q)) {
            $codes[] = 'USD';
        }
        $crypto = array_intersect($keys, ['bitcoin', 'ethereum', 'solana', 'tether', 'usd-coin']);
        $codes = array_values(array_unique(array_filter($codes, fn ($c) => in_array($c, $knownCodes, true) && ($c !== 'USD' || ! $crypto))));
        if (! $budget && ! $keys && ! $codes) {
            return $missing;
        }
        $query = DB::table('money_records')->where(function ($where) use ($keys, $budget, $codes) {
            if ($budget) {
                $where->orWhere('kind', 'budget');
            }
            if ($keys) {
                $where->orWhere(fn ($sub) => $sub->whereIn('kind', ['economy', 'fuel', 'fuel_news', 'crypto'])->whereIn('record_key', $keys));
            }
            if ($codes) {
                $where->orWhere(fn ($sub) => $sub->where('kind', 'fx')->whereIn('record_key', $codes));
            }
        });
        $rows = $this->latest($query, $years, $period)->filter(fn ($row) => match ($row['kind']) {
            'fuel', 'fuel_news' => FuelChange::valid($row),
            'budget' => in_array($row['stage'] ?? '', ['enacted', 'proposal'], true) && is_numeric($row['value'] ?? null),
            'economy' => isset($row['unit']) && is_numeric($row['value'] ?? null),
            default => is_numeric($row['value'] ?? null) && $row['value'] > 0,
        });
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
        })->unique(function ($row) use ($years) {
            // Budget keys contain the year. Without an explicit year, keep only the newest of each stage.
            $key = $row['kind'] === 'budget' ? preg_replace('/^\d{4}-/', '', $row['key']) : $row['key'];

            return $row['kind'].'-'.$key.(count($years) > 1 ? substr($row['period'], 0, 4) : '');
        })
            ->sortBy(function ($row) use ($matches) {
                $key = preg_replace('/^\d{4}-[a-z]+-/', '', $row['key']);

                return $matches[$key] ?? (($row['stage'] ?? '') === 'enacted' ? 200 : 201);
            })->take(4);
        if ($records->isEmpty()) {
            return $missing;
        }
        $statuses = $this->statuses($records);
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
                $bulletinDate = Carbon::parse($period, 'Asia/Manila')->format('M j, Y');
                $checkedAt = Carbon::parse($row['checked_at'], 'UTC')->timezone('Asia/Manila')->format('M j, Y H:i');
                $inverse = $value > 0 ? rtrim(rtrim(number_format(1 / $value, 8), '0'), '.') : null;
                $text = 'BSP reference bulletin for '.$bulletinDate.'. ₱1 = '.$inverse.' '.$row['key'].' before spreads and transfer fees. PesoLens checked this record at '.$checkedAt.' PHT.';
                $path = '/exchange';
            } elseif ($row['kind'] === 'crypto') {
                $title .= ' · '.Carbon::parse($period)->timezone('Asia/Manila')->format('M j, Y H:i').' PHT';
                $text = '$'.number_format($value, $value < 10 ? 6 : 2).' USD per coin. Indicative quote before fees and spreads.';
                $path = '/crypto';
            } elseif (in_array($row['kind'], ['fuel', 'fuel_news'], true)) {
                $title .= ' · '.$period;
                $text = ($row['kind'] === 'fuel' ? 'DOE reported a change of ' : 'Publisher reported an adjustment of ').FuelChange::label($row).' per liter. '.($row['conditions'] ?? 'Station prices vary.');
                $path = '/fuel';
            } else {
                if (in_array($row['key'], ['inflation', 'unemployment', 'international-reserves'], true) && preg_match('/^\d{4}-\d{2}-01$/', $period)) {
                    $period = Carbon::parse($period)->format('F Y');
                }
                $title .= ' · '.$period;
                $text = trim($value.(str_starts_with($row['unit'], '%') ? '' : ' ').$row['unit'].'. '.($row['basis'] ?? ''));
                $path = '/economy';
            }
            $answers[] = $this->card($row, $title, $text, $path, $statuses->get($row['source_name']));
        }

        return $this->respond($q, $answers);
    }

    private function respond(string $question, array $answers): array
    {
        return ['message' => 'Matching published figures', 'answered_at' => now('Asia/Manila')->toIso8601String(), 'answers' => $answers,
            'summary' => $this->summary->generate($question, $answers)];
    }

    private function statuses(Collection $records): Collection
    {
        // A publisher can change feed URLs while retaining its display name.
        return DB::table('money_sources')->whereIn('name', $records->pluck('source_name'))
            ->orderBy('checked_at')->pluck('status', 'name');
    }

    private function periodPrefix(string $q): ?string
    {
        if (preg_match('/\b(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|jun(?:e)?|jul(?:y)?|aug(?:ust)?|sep(?:tember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?) (?:19|20)\d{2}\b/', $q, $date)) {
            return Carbon::parse('1 '.$date[0])->format('Y-m');
        }
        if (preg_match('/\b(?:19|20)\d{2} \d{2}(?: \d{2})?\b/', $q, $date)) {
            return str_replace(' ', '-', $date[0]);
        }

        return null;
    }

    private function latest(Builder $query, array $years, ?string $period, int $limit = 80): Collection
    {
        if ($period) {
            $query->where('period', 'like', $period.'%');
        }
        if ($years) {
            $query->whereIn(DB::raw('substr(period,1,4)'), $years);
        }
        $today = now('Asia/Manila')->toDateString();
        $query->where('period', '!=', '')->where(fn ($q) => $q->where('kind', 'budget')
            ->orWhere(fn ($quarter) => $quarter->where('period', 'like', '%-Q%')->whereRaw('substr(period,1,4) <= ?', [substr($today, 0, 4)]))
            ->orWhereRaw('substr(period,1,10) <= ?', [$today]));
        // Rank each series in SQL before decoding any payloads, including comparisons across years.
        $partition = count($years) > 1 ? 'kind,record_key,substr(period,1,4)' : 'kind,record_key';
        $ranked = $query->select(['kind', 'record_key', 'payload', 'source_url', 'source_name', 'checked_at', 'period'])
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY $partition ORDER BY period DESC, checked_at DESC, id DESC) as position");

        return DB::query()->fromSub($ranked, 'observations')->where('position', 1)->orderByDesc('period')->orderBy('record_key')->limit($limit)->get()
            ->filter(fn ($row) => str_starts_with($row->source_url, 'https://') && filter_var($row->source_url, FILTER_VALIDATE_URL))
            ->map(function ($row) {
                $data = json_decode($row->payload, true);
                if (! is_array($data) || empty($data['title']) || ($data['kind'] ?? '') !== $row->kind
                    || ($data['key'] ?? '') !== $row->record_key || (string) ($data['period'] ?? '') !== $row->period) {
                    return null;
                }

                return [...$data, 'source_url' => $row->source_url, 'source_name' => $row->source_name, 'checked_at' => $row->checked_at];
            })->filter();
    }

    private function card(array $row, string $title, string $text, string $path, ?string $status): array
    {
        $now = now('Asia/Manila');
        $checked = Carbon::parse($row['checked_at'], 'UTC')->timezone('Asia/Manila');
        $hours = match ($row['kind']) {
            'crypto' => 2, 'news' => 6, 'fx' => 48, default => 192,
        };
        $stale = $status !== 'ok' || $checked->lt($now->copy()->subHours($hours)) || match ($row['kind']) {
            'crypto', 'news' => Carbon::parse($row['period'])->lt($now->copy()->subHours($hours)),
            'fx' => $row['period'] < $now->copy()->subDays(4)->toDateString(),
            'fuel', 'fuel_news' => $row['period'] <= $now->copy()->subDays(8)->toDateString(),
            default => false,
        };

        return ['title' => $title, 'text' => $text, 'source' => urldecode($row['source_name']), 'url' => $row['source_url'],
            'path' => $path, 'stale' => $stale, 'check' => ($stale ? 'Saved record · check source for updates · ' : 'Checked ').$checked->format('M j, Y H:i').' PHT'];
    }

    private function headlines(string $q, array $years, ?string $period): array
    {
        $query = DB::table('money_records')->where('kind', 'news');
        $terms = array_diff(explode(' ', $q), $years, ['news', 'headline', 'headlines', 'latest', 'today', 'recent', 'current', 'show', 'me', 'the', 'on', 'about', 'money', 'philippine', 'in', 'ph', 'balita', 'mga', 'ang', 'sa', 'ng', 'bagong']);
        if ($period) {
            $month = Carbon::createFromFormat('!Y-m', substr($period, 0, 7));
            $terms = array_diff($terms, explode('-', $period), [strtolower($month->format('M')), strtolower($month->format('F'))]);
        }
        foreach (array_slice($terms, 0, 4) as $term) {
            $query->whereRaw('lower(title) LIKE ?', ['%'.$term.'%']);
        }
        $rows = $this->latest($query, $years, $period, 12)->unique('title')->take(4);
        $statuses = $this->statuses($rows);

        return $rows->map(fn ($row) => $this->card($row, $row['title'], 'Published '.Carbon::parse($row['period'])->timezone('Asia/Manila')->format('M j, Y H:i').' PHT. Open the article for context.', '/news', $statuses->get($row['source_name'])))->values()->all();
    }

    private function banks(string $q, array $years, ?string $period): array
    {
        $savings = preg_match('/\b(savings?|interest rate)\b/', $q);
        $customer = preg_match('/\b(corporate|business)\b/', $q) ? 'corporate' : 'personal';
        $kinds = $savings ? ['bank_savings'] : ['bank_fee'];
        if (! $savings && $customer === 'personal' && ! preg_match('/\b(pesonet|bsp)\b/', $q)) {
            $kinds[] = 'bank_transfer';
        }
        $rows = $this->latest(DB::table('money_records')->whereIn('kind', $kinds), $years, $period, 500);
        $rows = $rows->filter(function ($row) use ($q) {
            $brand = InstitutionBranding::find($row['title']);
            foreach ([$row['title'], $brand['name'] ?? '', ...($brand['aliases'] ?? [])] as $name) {
                $alias = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($name)));
                if (strlen($alias) >= 2 && str_contains(' '.$q.' ', ' '.$alias.' ')) {
                    return true;
                }
            }

            return false;
        })->take(4);
        $statuses = $this->statuses($rows);
        $answers = [];
        foreach ($rows as $row) {
            $title = $row['title'].' · '.$row['period'];
            $text = $row['conditions'] ?? '';
            if ($row['kind'] === 'bank_fee') {
                $fees = [];
                foreach (['InstaPay', 'PESONet'] as $rail) {
                    $fee = $row[strtolower($rail).'_'.$customer] ?? null;
                    if ($fee !== null) {
                        $fees[] = $rail.' '.match ($fee) {
                            'FREE' => '₱0 subject to conditions', '*' => 'receiver only', '**' => 'unavailable', default => $fee,
                        };
                    }
                }
                if (! $fees) {
                    continue;
                }
                $text = ucfirst($customer).' · '.implode(' · ', $fees).'. '.$text;
            } elseif ($row['kind'] === 'bank_savings' && is_numeric($row['rate_percent'] ?? null)) {
                $text = $row['rate_percent'].'% p.a. ('.($row['rate_type'] ?? 'gross').'). '.$text;
            } elseif ($row['kind'] !== 'bank_transfer' || ! $text) {
                continue;
            }
            $answers[] = $this->card($row, $title, $text, '/banks', $statuses->get($row['source_name']));
        }

        return $answers;
    }
}
