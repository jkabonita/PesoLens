<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class MoneyData
{
    public function payload(): array
    {
        $sources = DB::table('money_sources')->orderBy('cadence')->orderBy('name')->get()->map(function ($source) {
            $source->checked_at = Carbon::parse($source->checked_at, 'UTC')->toIso8601String();
            $source->next_check_at = Carbon::parse($source->next_check_at, 'UTC')->toIso8601String();

            return $source;
        });
        $all = DB::table('money_records')->orderByDesc('period')->orderByDesc('id')->get()->map(function ($row) use ($sources) {
            $item = json_decode($row->payload, true);
            $source = $sources->firstWhere('name', $row->source_name);
            $item['checked_at'] = Carbon::parse($row->checked_at, 'UTC')->toIso8601String();
            $item['checked_date'] = Carbon::parse($row->checked_at, 'UTC')->timezone('Asia/Manila')->toDateString();
            $item['source_status'] = $source?->status ?? 'unknown';
            $item['stale'] = Carbon::parse($row->checked_at, 'UTC')->lt(now()->subDays($row->kind === 'fx' ? 2 : 8));

            return $item;
        });
        $fxDate = $all->where('kind', 'fx')->max('period');

        return [
            'brand' => 'PesoLens', 'fx' => $all->where('kind', 'fx')->where('period', $fxDate)->sortBy('key')->values(),
            'fx_date' => $fxDate, 'economy' => $all->where('kind', 'economy')->unique('key')->values(),
            'fx_stale' => $fxDate ? Carbon::parse($fxDate, 'Asia/Manila')->lt(now('Asia/Manila')->startOfDay()->subDays(4)) : true,
            'economy_history' => $all->where('kind', 'economy')->values(),
            'budgets' => $all->where('kind', 'budget')->values(),
            'bank_fees' => $all->where('kind', 'bank_fee')->unique('key')->values(),
            'institutions' => $all->where('kind', 'institution')->unique('key')->sortBy('title')->values(),
            'fuel_news' => $all->where('kind', 'fuel_news')->unique('key')->values(),
            'transfers' => $all->where('kind', 'bank_transfer')->unique('key')->values(),
            'savings' => $all->where('kind', 'bank_savings')->unique('key')->values(),
            'fuel' => $all->where('kind', 'fuel')->unique('key')->values(),
            'fuel_history' => $all->where('kind', 'fuel')->values(),
            'news' => $all->where('kind', 'news')->unique('key')->take(150)->values(),
            'documents' => $all->where('kind', 'document')->values(), 'sources' => $sources,
            'schedule' => ['weekly' => 'Tuesday 08:00 Asia/Manila', 'fx' => 'Weekdays 10:30 Asia/Manila', 'news' => 'Daily 08:15 Asia/Manila', 'financial_source_requests_on_page_load' => false, 'llm_requests_on_page_load' => false, 'location_requests_on_page_load' => 'Automatic unless disabled; browser permission applies', 'remote_logos' => true],
        ];
    }
}
