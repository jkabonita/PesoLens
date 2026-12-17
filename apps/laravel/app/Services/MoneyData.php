<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MoneyData
{
    public function payload(?string $topic = null): array
    {
        $publishers = collect(json_decode(file_get_contents(base_path('../../services/ingestion/news_sources.json')), true));
        $sources = DB::table('money_sources')->orderBy('cadence')->orderBy('name')->get()->map(function ($source) {
            $source->checked_at = Carbon::parse($source->checked_at, 'UTC')->toIso8601String();
            $source->next_check_at = Carbon::parse($source->next_check_at, 'UTC')->toIso8601String();

            return $source;
        });
        $byName = $sources->keyBy('name');
        $hosts = [];
        foreach ($publishers as $publisher) {
            foreach ($publisher['hosts'] as $host) {
                $hosts[$host] ??= $publisher['name'];
            }
        }
        // The API and exports retain all series. Pages only fetch the datasets they display.
        $kinds = match ($topic) {
            'overview' => ['budget', 'economy', 'fx'],
            'exchange' => ['fx'],
            'global' => ['fx'],
            'economy' => ['economy'],
            'budgets' => ['budget', 'document'],
            'banks' => ['bank_fee', 'institution', 'bank_transfer', 'bank_savings'],
            'fuel' => ['fuel', 'fuel_news'],
            'crypto' => ['crypto', 'crypto_history'],
            default => [],
        };
        $query = DB::table('money_records')->select(['source_name', 'kind', 'payload', 'checked_at', 'source_url']);
        if ($topic !== null) {
            $query->whereIn('kind', match ($topic) {
                'source-health' => [], 'overview' => $kinds, default => [...$kinds, 'source_context'],
            });
            if ($topic !== 'source-health') {
                $headlines = DB::table('money_records')->where('kind', 'news')->orderByDesc('period')->orderByDesc('id')
                    ->select('id')->limit($topic === 'overview' ? 40 : 550);
                $query->orWhereIn('id', $headlines);
            }
        }
        $now = now('UTC');
        $all = $query->orderByDesc('period')->orderByDesc('id')->get()->map(function ($row) use ($byName, $hosts, $now) {
            $item = json_decode($row->payload, true);
            $source = $byName->get($row->source_name);
            $checked = Carbon::parse($row->checked_at, 'UTC');
            $item['checked_at'] = $checked->toIso8601String();
            $item['checked_date'] = $checked->timezone('Asia/Manila')->toDateString();
            $item['source_status'] = $source?->status ?? 'unknown';
            $hours = match ($row->kind) {
                'crypto','crypto_history' => 2,
                'news' => 6,
                'source_context','fx' => 48,
                default => 192,
            };
            $timestamp = in_array($row->kind, ['crypto', 'crypto_history']) && isset($item['provider_updated_at'])
                ? Carbon::parse($item['provider_updated_at'])->timestamp : $checked->timestamp;
            $item['stale'] = $now->timestamp - $timestamp > $hours * 3600
                || ($row->kind === 'source_context' && $source && $source->status !== 'ok');
            if ($row->kind === 'news') {
                $host = parse_url($row->source_url, PHP_URL_HOST);
                $item['publisher'] = $hosts[$host] ?? $item['publisher'] ?? preg_replace('/ (headlines|feed)$/', '', $row->source_name);
            }

            return $item;
        });
        $fxDate = $all->where('kind', 'fx')->max('period');
        $news = $all->where('kind', 'news')->groupBy('key')->map(fn ($rows) => $rows->sortBy(fn ($row) => empty($row['published_at']) ? 2 : (($row['retrieval_method'] ?? '') === 'crawl4ai-google-news' ? 1 : 0)
        )->first())->sortByDesc(fn ($row) => $row['published_at'] ?? '')->values();
        $globalCodes = collect(['USD', 'SGD', 'JPY', 'EUR', 'AUD', 'SAR', 'HKD', 'CAD', 'GBP']);
        $globalNews = $news->filter(function ($item) {
            return preg_match('/remittance|OFW|overseas|cross-border|global|foreign|Japan|Singapore|United States|Saudi|Australia|Canada|Europe|ADB|World Bank/i', ($item['title'] ?? '').' '.($item['description'] ?? ''));
        })->take(12)->values();

        return [
            'brand' => 'PesoLens', 'fx' => $all->where('kind', 'fx')->where('period', $fxDate)->sortBy('key')->values(),
            'fx_date' => $fxDate, 'economy' => $all->where('kind', 'economy')->unique('key')->values(),
            'global_fx' => $all->where('kind', 'fx')->whereIn('key', $globalCodes)->sortBy(fn ($item) => $globalCodes->search($item['key']))->values(),
            'global_news' => $globalNews,
            'crypto' => $all->where('kind', 'crypto')->unique('key')->sortBy('rank')->values(),
            'crypto_history' => $all->where('kind', 'crypto_history')->sortByDesc('provider_updated_at')->unique('key')->keyBy('key'),
            'news_checked_at' => $sources->filter(fn ($source) => $source->status === 'ok' && str_ends_with($source->name, ' headlines'))->max('checked_at'),
            'crypto_news' => $news->where('category', 'crypto')->take(30)->values(),
            'fx_stale' => $fxDate ? Carbon::parse($fxDate, 'Asia/Manila')->lt(now('Asia/Manila')->startOfDay()->subDays(4)) : true,
            'economy_history' => $all->where('kind', 'economy')->values(),
            'budgets' => $all->where('kind', 'budget')->values(),
            'bank_fees' => $all->where('kind', 'bank_fee')->unique('key')->sortBy('title')->values(),
            'institutions' => $all->where('kind', 'institution')->unique('key')->sortBy('title')->values(),
            'fuel_news' => $all->where('kind', 'fuel_news')->unique('key')->values(),
            'transfers' => $all->where('kind', 'bank_transfer')->unique('key')->values(),
            'savings' => $all->where('kind', 'bank_savings')->unique('key')->values(),
            'fuel' => $all->where('kind', 'fuel')->unique('key')->values(),
            'fuel_history' => $all->where('kind', 'fuel')->values(),
            'news' => $news->reject(fn ($item) => preg_match('/rice terraces.*cultural|cultural.*rice terraces/i', $item['title']))->take(500)->values(),
            'publishers' => $publishers,
            'documents' => $all->where('kind', 'document')->values(), 'sources' => $sources,
            'section_context' => $all->where('kind', 'source_context')->values(),
            'schedule' => [
                'daily' => 'Daily 09:05 Asia/Manila for economic data and section links. Section links become stale after 48 hours.',
                'weekly' => 'Tuesday 08:00 Asia/Manila', 'fx' => 'Weekdays 10:30 Asia/Manila',
                'news' => 'Every three hours at minute 15 Asia/Manila. Stale after six hours.',
                'crypto' => 'Hourly at minute 45. Stale after two hours.',
                'institution_images' => config('sahodcheck.hosted_refresh') ? 'Bundled with each release' : 'Tuesday 08:20 Asia/Manila',
                'financial_source_requests_on_page_load' => false, 'llm_requests_on_page_load' => false,
                'location_requests_on_page_load' => 'Only after opting in. Browser permission applies.', 'remote_logos' => false,
            ],
        ];
    }
}
