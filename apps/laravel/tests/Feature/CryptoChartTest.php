<?php

namespace Tests\Feature;

use App\Services\CryptoChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CryptoChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_assets_render_real_history_with_accessible_controls_and_no_remote_requests(): void
    {
        Http::preventStrayRequests();
        $stamp = now()->startOfHour();
        foreach (['bitcoin', 'ethereum', 'solana', 'tether', 'usd-coin'] as $key) {
            $prices = [];
            for ($i = 0; $i <= 168; $i++) {
                $prices[] = [$stamp->copy()->subHours(168 - $i)->getTimestampMs(), 1 + $i / 1000];
            }
            $quote = ['kind' => 'crypto', 'key' => $key, 'title' => ucfirst($key), 'period' => $stamp->toIso8601String(),
                'value' => 1.168, 'symbol' => 'COIN', 'rank' => 1, 'market_cap_usd' => 1000, 'volume_24h_usd' => 10,
                'change_24h_percent' => 1, 'provider' => 'CoinGecko', 'provider_updated_at' => $stamp->toIso8601String(),
                'asset_url' => 'https://www.coingecko.com/en/coins/'.$key, 'source_name' => 'CoinGecko', 'source_url' => 'https://api.coingecko.com/'];
            $history = [...$quote, 'kind' => 'crypto_history', 'period' => 'rolling-7d', 'prices' => $prices];
            foreach ([$quote, $history] as $row) {
                DB::table('money_records')->insert(['fingerprint' => hash('sha256', $row['kind'].$key),
                    'kind' => $row['kind'], 'record_key' => $key, 'title' => $row['title'], 'period' => $row['period'],
                    'source_name' => $row['source_name'], 'source_url' => $row['source_url'], 'checked_at' => $stamp, 'payload' => json_encode($row)]);
            }
        }
        $html = $this->get('/crypto')->assertOk()->assertSee('Price observations and exact values')->content();
        $this->assertSame(5, substr_count($html, 'data-crypto-asset='));
        $this->assertSame(10, substr_count($html, 'data-chart-range='));
        $this->assertSame(10, substr_count($html, 'data-chart-slider'));
        $this->assertStringContainsString('does not start at zero', $html);
        Http::assertNothingSent();
    }

    public function test_flat_stablecoin_series_has_finite_coordinates_and_preserves_samples(): void
    {
        $end = now()->getTimestampMs();
        $prices = [[$end - 86400000, 1], [$end - 3600000, 1], [$end, 1]];
        $chart = CryptoChart::build($prices, 24);
        $this->assertCount(3, $chart['points']);
        $this->assertEquals(0, $chart['change']);
        $this->assertStringNotContainsString('INF', $chart['path']);
        $this->assertStringNotContainsString('NAN', $chart['path']);
    }
}
