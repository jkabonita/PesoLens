<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SectionContext
{
    public static function sourceKey(string $url, string $name): string
    {
        // A context check and a financial parser may share one URL but have different outcomes.
        return hash('sha256', (str_ends_with($name, ' context') ? 'context|' : '').$url);
    }

    public static function validateRecord(array $item): void
    {
        Validator::make($item, [
            'sections' => 'required|array|min:1|max:10',
            'sections.*' => 'required|in:wages,economy,exchange,budgets,banks,fuel,news,crypto,taxes,location',
            'description' => 'present|nullable|string|max:360',
            'links' => 'required|array|min:1|max:8',
            'links.*.title' => 'required|string|max:250',
            'links.*.url' => 'required|url:https|max:2048',
        ])->validate();
        $sources = json_decode(file_get_contents(base_path('../../services/ingestion/section_sources.json')), true);
        $source = collect($sources)->firstWhere('url', $item['source_url']);
        if (! $source || $source['sections'] !== $item['sections']) {
            throw new \InvalidArgumentException('Unregistered section context source or section mapping');
        }
        $host = preg_replace('/^www\./', '', parse_url($source['url'], PHP_URL_HOST));
        foreach ($item['links'] as $link) {
            $url = parse_url($link['url']);
            if (preg_replace('/^www\./', '', $url['host'] ?? '') !== $host || isset($url['user']) || isset($url['pass']) || ($url['port'] ?? 443) !== 443) {
                throw new \InvalidArgumentException('Section context link is outside its approved source');
            }
        }
    }

    public function forSection(string $section, ?Collection $items = null): Collection
    {
        if ($items !== null) {
            return $items->filter(fn ($item) => in_array($section, $item['sections'], true))->values();
        }
        $sources = DB::table('money_sources')->where('name', 'like', '% context')->get()->keyBy('name');

        return DB::table('money_records')->where('kind', 'source_context')->get()->map(function ($row) use ($sources) {
            $item = json_decode($row->payload, true);
            $item['checked_at'] = Carbon::parse($row->checked_at, 'UTC')->toIso8601String();
            $source = $sources->get($row->source_name);
            $item['source_status'] = $source?->status ?? 'unknown';
            $item['stale'] = Carbon::parse($row->checked_at, 'UTC')->lt(now()->subHours(48)) || ($source && $source->status !== 'ok');

            return $item;
        })->filter(fn ($item) => in_array($section, $item['sections'] ?? [], true))->values();
    }

    public function headlinesForSection(string $section, ?Collection $items = null): Collection
    {
        $patterns = [
            'wages' => '/wage|salary|salaries|employment|labor|labour|poverty|cost of living|inflation/i',
            'economy' => '/GDP|inflation|economic|economy|employment|trade|export|import|reserves/i',
            'exchange' => '/peso|dollar|currency|exchange|remittance|forex/i',
            'budgets' => '/budget|appropriation|bicam|public spending/i',
            'banks' => '/bank|deposit|savings|wallet|InstaPay|PESONet|GCash|remittance/i',
            'fuel' => '/fuel|gasoline|diesel|kerosene|oil price|LPG|energy|electricity/i',
            'taxes' => '/tax|\bBIR\b|SSS|PhilHealth|Pag-IBIG|contribution/i',
            'location' => '/regional|region|province|local wage|minimum wage/i',
        ];
        if (! isset($patterns[$section])) {
            return collect();
        }

        $items ??= DB::table('money_records')->where('kind', 'news')->orderByDesc('period')->limit(500)->get()
            ->map(fn ($row) => [...json_decode($row->payload, true), 'checked_at' => Carbon::parse($row->checked_at, 'UTC')->toIso8601String(), 'stale' => Carbon::parse($row->checked_at, 'UTC')->lt(now()->subHours(6))]);

        return $items->filter(fn ($item) => ($section === 'banks' && in_array($item['category'] ?? '', ['banking', 'loans'], true))
            || ($section === 'economy' && ($item['category'] ?? '') === 'investments')
            || preg_match($patterns[$section], $item['title']))
            ->unique('key')->take(6)->values();
    }
}
