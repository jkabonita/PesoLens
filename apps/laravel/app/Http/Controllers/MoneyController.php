<?php

namespace App\Http\Controllers;

use App\Services\MoneyData;
use App\Services\PhilippineRegion;
use Illuminate\Http\Request;

class MoneyController extends Controller
{
    public function __invoke(Request $request, MoneyData $data)
    {
        $topic = $request->route('topic');
        $payload = $data->payload($request->is('api/*') ? null : ($topic ?? 'overview'));

        if ($request->is('api/*')) {
            return response()->json($payload);
        }
        $enacted = $payload['budgets']->first(fn ($row) => $row['stage'] === 'enacted' && str_ends_with($row['key'], '-total'));
        $payload += [
            'usd' => $payload['fx']->firstWhere('key', 'USD'),
            'enacted' => $enacted,
            'proposed' => $payload['budgets']->first(fn ($row) => $row['stage'] === 'proposal' && str_ends_with($row['key'], '-total')),
            'sectors' => $payload['budgets']->filter(fn ($row) => $row['stage'] === 'enacted' && $row['fiscal_year'] === ($enacted['fiscal_year'] ?? null) && ! str_ends_with($row['key'], '-total'))->sortByDesc('value'),
            'regionNames' => PhilippineRegion::NAMES,
        ];
        $titles = ['economy' => 'Economy & inflation', 'exchange' => 'Official exchange rates', 'global' => 'Global money links', 'budgets' => 'Public budgets', 'banks' => 'Banks & e-wallets', 'fuel' => 'Fuel watch', 'news' => 'Money headlines', 'crypto' => 'Crypto market watch', 'taxes' => 'Tax & take-home pay', 'location' => 'Your region', 'source-health' => 'Sources & freshness'];
        if ($topic) {
            abort_unless(isset($titles[$topic]), 404);

            return view('money.topic', [...$payload, 'topic' => $topic, 'pageTitle' => $titles[$topic]]);
        }

        return view('money', $payload);
    }
}
