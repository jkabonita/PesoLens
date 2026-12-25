<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class MoneyRefreshTest extends TestCase
{
    use RefreshDatabase;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->temporaryStorage = sys_get_temp_dir().'/pesolens-money-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->temporaryStorage);
        mkdir($this->temporaryStorage.'/app/private', 0750, true);
        Process::fake(['*' => Process::result(exitCode: 0)]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function prepareResult(string $status, string $checked, float $value = 64, bool $reverse = false): void
    {
        $rows = [];
        foreach (['USD', 'EUR'] as $key) {
            $rows[] = ['kind' => 'fx', 'key' => $key, 'title' => $key, 'period' => '2026-12-11', 'value' => $value,
                'source_name' => 'BSP', 'source_url' => 'https://www.bsp.gov.ph/'];
        }
        file_put_contents($this->temporaryStorage.'/app/private/money-fx.json', json_encode([
            'records' => $reverse ? array_reverse($rows) : $rows,
            'checks' => [['name' => 'BSP', 'url' => 'https://www.bsp.gov.ph/', 'status' => $status,
                'cadence' => 'daily', 'checked_at' => $checked, 'next_check_at' => '2026-12-16T10:30:00+08:00', 'cached' => false]],
        ]));
    }

    public function test_source_hash_ignores_row_order_and_changes_only_with_data(): void
    {
        $this->prepareResult('ok', '2026-12-12T10:30:00+08:00');
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertSuccessful();
        $before = DB::table('scraper_runs')->first();
        $this->prepareResult('ok', '2026-12-13T10:30:00+08:00', reverse: true);
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertSuccessful();
        $same = DB::table('scraper_runs')->first();
        $this->assertSame($before->last_payload_hash, $same->last_payload_hash);
        $this->assertSame($before->last_data_changed_at, $same->last_data_changed_at);
        $this->assertNotSame($before->last_checked_at, $same->last_checked_at);
        $this->prepareResult('ok', '2026-12-14T10:30:00+08:00', 65);
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertSuccessful();
        $this->assertNotSame($before->last_payload_hash, DB::table('scraper_runs')->value('last_payload_hash'));
        $this->assertDatabaseCount('money_records', 2);
    }

    public function test_parser_review_retains_record_and_previous_hash(): void
    {
        $this->prepareResult('ok', '2026-12-12T10:30:00+08:00');
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertSuccessful();
        $hash = DB::table('scraper_runs')->value('last_payload_hash');
        $this->prepareResult('review', '2026-12-13T10:30:00+08:00', 99);
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertFailed();
        $this->assertSame($hash, DB::table('scraper_runs')->value('last_payload_hash'));
        $this->assertDatabaseHas('money_sources', ['status' => 'review']);
        $this->assertEquals(64, json_decode(DB::table('money_records')->first()->payload, true)['value']);
    }

    public function test_news_isolates_invalid_publishers_and_requires_a_usable_headline(): void
    {
        $checked = now()->toIso8601String();
        $checks = $records = [];
        foreach (['Good headlines', 'Bad headlines', 'BSP inflation'] as $i => $name) {
            $url = 'https://example.org/feed/'.$i;
            $checks[] = ['name' => $name, 'url' => $url, 'status' => 'ok', 'cadence' => 'hourly',
                'checked_at' => $checked, 'next_check_at' => now()->addHours(3)->toIso8601String(), 'cached' => false];
            $records[] = ['kind' => $i === 2 ? 'economy' : 'news', 'key' => 'entry'.$i, 'title' => 'Inflation report',
                'source_name' => $name, 'source_url' => $i === 1 ? $url.' invalid' : $url, 'period' => '2026-12', 'value' => 2];
        }
        $path = $this->temporaryStorage.'/app/private/money-news.json';
        file_put_contents($path, json_encode(compact('checks', 'records')));
        $this->artisan('pesolens:refresh', ['--news' => true, '--direct-news' => true])->assertSuccessful();
        Process::assertRan(fn ($process) => in_array('--direct-news', $process->command, true));
        $this->assertDatabaseHas('money_sources', ['name' => 'Bad headlines', 'status' => 'review']);
        $this->assertDatabaseMissing('money_records', ['source_name' => 'Bad headlines']);
        $this->assertDatabaseHas('money_records', ['source_name' => 'Good headlines']);

        $checks[0]['status'] = 'failed';
        file_put_contents($path, json_encode(compact('checks', 'records')));
        $this->artisan('pesolens:refresh', ['--news' => true])->expectsOutput('Refresh failed: no usable sources')->assertFailed();
        $this->assertDatabaseHas('money_records', ['source_name' => 'Good headlines']);
    }

    public function test_mutually_exclusive_modes_do_not_run_python(): void
    {
        $this->artisan('pesolens:refresh', ['--fx' => true, '--direct-news' => true])->assertFailed();
        $this->artisan('pesolens:refresh', ['--fx' => true, '--news' => true])->assertFailed();
        Process::assertNothingRan();
    }

    public function test_cloud_settings_reach_python_through_cached_application_config(): void
    {
        config(['sahodcheck.crawl4ai' => [
            'CRAWL4AI_ENABLED' => 'true', 'CRAWL4AI_API_KEY' => 'test-only-key',
            'CRAWL4AI_MAX_REQUESTS' => '2', 'CRAWL4AI_TIMEOUT' => '30',
        ]]);
        config(['sahodcheck.llamaparse' => ['LLAMAPARSE_ENABLED' => 'true', 'LLAMA_CLOUD_API_KEY' => 'test-parse-key', 'LLAMAPARSE_MAX_REQUESTS' => '2']]);
        $this->prepareResult('ok', '2026-12-12T10:30:00+08:00');
        $this->artisan('pesolens:refresh', ['--fx' => true])->assertSuccessful();
        Process::assertRan(fn ($process) => $process->environment['CRAWL4AI_API_KEY'] === 'test-only-key'
            && $process->environment['CRAWL4AI_ENABLED'] === 'true'
            && $process->environment['CRAWL4AI_MAX_REQUESTS'] === '2'
            && $process->environment['LLAMA_CLOUD_API_KEY'] === 'test-parse-key'
            && ! str_contains(implode(' ', $process->command), 'test-parse-key')
            && ! str_contains(implode(' ', $process->command), 'test-only-key'));
    }

    public function test_crypto_mode_imports_quotes_and_retains_them_on_provider_failure(): void
    {
        $checked = now()->toIso8601String();
        $row = ['kind' => 'crypto', 'key' => 'bitcoin', 'title' => 'Bitcoin', 'period' => $checked, 'value' => 50000,
            'provider_updated_at' => now()->subHours(3)->toIso8601String(), 'symbol' => 'BTC', 'rank' => 1,
            'source_name' => 'Crypto Data Aggregator', 'source_url' => 'https://crypto-data-aggregator.modelcontextprotocol.name/api/market/coins'];
        $check = ['name' => $row['source_name'], 'url' => $row['source_url'], 'status' => 'ok', 'cadence' => 'hourly',
            'checked_at' => $checked, 'next_check_at' => now()->addHour()->toIso8601String(), 'cached' => false];
        $path = $this->temporaryStorage.'/app/private/money-crypto.json';
        file_put_contents($path, json_encode(['records' => [$row], 'checks' => [$check]]));
        $this->artisan('pesolens:refresh', ['--crypto' => true])->assertSuccessful();
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('crypto.0.value', 50000)->assertJsonPath('crypto.0.stale', true);
        $check['status'] = 'failed';
        file_put_contents($path, json_encode(['records' => [], 'checks' => [$check]]));
        $this->artisan('pesolens:refresh', ['--crypto' => true])->assertFailed();
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('crypto.0.value', 50000)->assertJsonPath('crypto.0.source_status', 'failed');
    }

    public function test_history_updates_one_series_and_retains_chart_during_provider_failure(): void
    {
        $stamp = now()->startOfHour();
        $prices = [];
        for ($i = 0; $i <= 168; $i++) {
            $prices[] = [$stamp->copy()->subHours(168 - $i)->getTimestampMs(), 100 + $i / 10];
        }
        $row = ['kind' => 'crypto_history', 'key' => 'bitcoin', 'title' => 'Bitcoin history', 'period' => 'rolling-7d',
            'prices' => $prices, 'currency' => 'USD', 'provider' => 'CoinGecko direct fallback',
            'provider_updated_at' => $stamp->toIso8601String(), 'source_name' => 'CoinGecko history bitcoin',
            'source_url' => 'https://api.coingecko.com/api/v3/coins/bitcoin/market_chart?vs_currency=usd&days=7'];
        $check = ['name' => $row['source_name'], 'url' => $row['source_url'], 'status' => 'ok', 'cadence' => 'hourly',
            'checked_at' => $stamp->toIso8601String(), 'next_check_at' => $stamp->copy()->addHour()->toIso8601String(), 'cached' => false];
        $path = $this->temporaryStorage.'/app/private/money-crypto.json';
        file_put_contents($path, json_encode(['records' => [$row], 'checks' => [$check]]));
        $this->artisan('pesolens:refresh', ['--crypto' => true])->assertSuccessful();
        $row['prices'][168][1] = 120;
        file_put_contents($path, json_encode(['records' => [$row], 'checks' => [$check]]));
        $this->artisan('pesolens:refresh', ['--crypto' => true])->assertSuccessful();
        $this->assertDatabaseCount('money_records', 1);
        $this->getJson('/api/v1/money')->assertJsonPath('crypto_history.bitcoin.prices.168.1', 120)->assertJsonPath('crypto_history.bitcoin.stale', false);
        $check['status'] = 'failed';
        file_put_contents($path, json_encode(['records' => [], 'checks' => [$check]]));
        $this->artisan('pesolens:refresh', ['--crypto' => true])->assertFailed();
        $this->getJson('/api/v1/money')->assertJsonPath('crypto_history.bitcoin.prices.168.1', 120)->assertJsonPath('crypto_history.bitcoin.source_status', 'failed');
    }

    public function test_fuel_ranges_are_preserved_in_page_answers_and_csv(): void
    {
        $row = ['kind' => 'fuel', 'key' => 'kerosene', 'title' => 'Kerosene', 'period' => '2026-12-07', 'value' => null, 'value_min' => 0.6, 'value_max' => 0.65, 'conditions' => 'Station prices vary.', 'source_name' => 'DOE', 'source_url' => 'https://doe.gov.ph/'];
        $write = function ($row) {
            file_put_contents($this->temporaryStorage.'/app/private/money-fuel.json', json_encode(['records' => [$row], 'checks' => [['name' => 'DOE', 'url' => 'https://doe.gov.ph/', 'status' => 'ok', 'cadence' => 'daily', 'checked_at' => '2026-12-14T09:05:00+08:00', 'next_check_at' => '2026-12-15T09:05:00+08:00', 'cached' => false]]]));
        };
        $write($row);
        $this->artisan('pesolens:refresh', ['--fuel' => true])->assertSuccessful();
        $this->postJson('/api/v1/ask', ['question' => 'kerosene'])->assertOk()->assertJsonPath('answers.0.text', 'DOE reported a change of +₱0.60 to +₱0.65 per liter. Station prices vary.');
        $this->get('/fuel')->assertOk()->assertSee('+₱0.60 to +₱0.65');
        $this->assertStringContainsString(',0.6,0.65', $this->get('/exports/money.csv')->streamedContent());
        $write([...$row, 'value_min' => 0.8]);
        $this->artisan('pesolens:refresh', ['--fuel' => true])->assertFailed();
        $this->get('/fuel')->assertOk()->assertSee('+₱0.60 to +₱0.65');
    }
}
