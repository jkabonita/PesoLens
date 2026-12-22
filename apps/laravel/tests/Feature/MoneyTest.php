<?php

namespace Tests\Feature;

use App\Services\InstitutionBranding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_wages_and_banks_share_navigation_and_keep_regional_links_on_wages(): void
    {
        Http::preventStrayRequests();
        $this->artisan('sahod:import')->assertSuccessful();
        $wages = $this->get('/wages?region=I')->assertOk()->content();
        $banks = $this->get('/banks')->assertOk()->content();
        preg_match('/<nav[^>]*aria-label="Main navigation"[^>]*>(.*?)<\/nav>/s', $wages, $wageNav);
        preg_match('/<nav[^>]*aria-label="Main navigation"[^>]*>(.*?)<\/nav>/s', $banks, $bankNav);
        $stripActive = fn ($html) => preg_replace('/\s+>/', '>', preg_replace('/\s+aria-current="page"/', '', $html));
        $this->assertSame($stripActive($bankNav[1]), $stripActive($wageNav[1]));
        $this->assertStringContainsString('/wages?region=', $wages);
        $this->assertStringContainsString('Every Tuesday at 8:00 AM', $wages);
        $this->assertSame(1, substr_count($wages, '<main '));
        $this->assertSame(1, substr_count($wages, '<footer '));
        Http::assertNothingSent();
    }

    public function test_bank_identity_aliases_do_not_match_different_legal_institutions(): void
    {
        config(['institutions.logos' => [['name' => 'BPI', 'match' => 'BPI', 'aliases' => ['Bank of the Philippine Islands'], 'url' => '/assets/sahodcheck-mark.svg']]]);
        $this->assertSame('BPI', InstitutionBranding::find('Bank of the Philippine Islands')['name']);
        $this->assertNull(InstitutionBranding::find('BPI Direct BanKO, Inc., A Savings Bank'));
        $this->assertNull(InstitutionBranding::find('Own Bank, The Rural Bank of Cavite City, Inc.'));
        $this->assertSame('BDO', InstitutionBranding::initials('BDO Unibank, Inc.'));
        $this->assertStringContainsString('BPI', InstitutionBranding::searchTerms('Bank of the Philippine Islands'));
        $this->assertSame(InstitutionBranding::normalize('Metropolitan Bank & Trust Co.'), InstitutionBranding::normalize('Metropolitan Bank and Trust Company'));
    }

    public function test_headlines_preserve_date_precision_and_map_legacy_publisher_names(): void
    {
        $story = ['title' => 'Inflation update', 'publisher' => 'GMA News', 'category' => 'economy', 'source_url' => 'https://www.gmanetwork.com/news/money/example/story/', 'published_at' => '2026-12-11', 'source_name' => 'GMA Companies headlines'];
        $html = view('money.news-card', compact('story'))->render();
        $this->assertStringContainsString('Published Dec 11, 2026', $html);
        $this->assertStringNotContainsString('PHT', $html);
        $story['published_at'] = '2026-12-11T12:30:00Z';
        $html = view('money.news-card', compact('story'))->render();
        $this->assertStringContainsString('8:30 PM PHT', $html);
        unset($story['publisher']);
        $payload = ['kind' => 'news', 'key' => 'legacy-gma', 'period' => '2026-12-11', ...$story];
        DB::table('money_records')->insert(['fingerprint' => str_repeat('e', 64), 'kind' => 'news', 'record_key' => $payload['key'], 'period' => $payload['period'], 'title' => $payload['title'], 'source_url' => $payload['source_url'], 'source_name' => $payload['source_name'], 'checked_at' => now(), 'payload' => json_encode($payload)]);
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('news.0.publisher', 'GMA News');
    }

    public function test_new_topics_filter_by_publisher_and_surface_on_related_pages(): void
    {
        foreach ([
            ['loans', 'SSS expands LoanLite', 'Social Security System', 'www.sss.gov.ph', 'banks'],
            ['investments', 'PSEi closes higher', 'BusinessWorld', 'bworldonline.com', 'economy'],
            ['crypto', 'Local exchange lists USDC', 'Fintech News Philippines', 'fintechnews.ph', 'crypto'],
        ] as [$category, $title, $publisher, $host, $section]) {
            $row = ['kind' => 'news', 'key' => $category, 'title' => $title, 'category' => $category,
                'source_name' => $publisher.' headlines', 'source_url' => 'https://'.$host.'/story/', 'published_at' => '2026-12-14'];
            DB::table('money_records')->insert(['fingerprint' => hash('sha256', $category), 'kind' => 'news',
                'record_key' => $category, 'period' => $row['published_at'], 'title' => $title, 'source_url' => $row['source_url'],
                'source_name' => $row['source_name'], 'payload' => json_encode($row), 'checked_at' => now('UTC')]);
            $this->get('/news')->assertOk()->assertSee('<option value="'.$category.'">', false)
                ->assertSee('data-topic="'.$category.'" data-publisher="'.$publisher.'"', false);
            $this->get('/'.$section)->assertOk()->assertSee($title);
        }
    }

    public function test_money_home_renders_without_seed_data_or_external_requests(): void
    {
        Http::preventStrayRequests();
        $this->get('/')->assertOk()->assertSee('PesoLens')->assertSee('Philippine money overview');
        foreach (['economy', 'exchange', 'budgets', 'banks', 'fuel', 'news', 'crypto', 'taxes', 'location', 'sources'] as $path) {
            $this->get('/'.$path)->assertOk();
        }
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('brand', 'PesoLens')->assertJsonCount(0, 'fx');
        Http::assertNothingSent();
    }

    public function test_ip_region_mapping_handles_provinces_nir_and_overseas(): void
    {
        $this->postJson('/api/v1/location/map', ['country_code' => 'PH', 'province' => 'Negros Occidental', 'region' => 'Western Visayas'])->assertOk()->assertJsonPath('region', 'NIR');
        $this->postJson('/api/v1/location/map', ['country_code' => 'PH', 'region' => 'Pampanga'])->assertOk()->assertJsonPath('region', 'III');
        $this->postJson('/api/v1/location/map', ['country_code' => 'US', 'region' => 'Central Luzon'])->assertOk()->assertJsonPath('region', null);
        $this->postJson('/api/v1/location/map', ['country_code' => 'PH', 'region' => 'Uncertain area'])->assertOk()->assertJsonPath('region', null);
    }

    public function test_device_location_rounds_coordinates_caches_provider_and_omits_raw_location(): void
    {
        Cache::flush();
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['address' => ['country_code' => 'ph', 'state' => 'Central Luzon', 'province' => 'Pampanga', 'city' => 'Angeles']], 200)]);
        $data = ['latitude' => 15.146392, 'longitude' => 120.584839];
        $this->postJson('/api/v1/location/device', $data)->assertOk()->assertJsonPath('region', 'III')->assertJsonMissingPath('latitude')->assertJsonMissingPath('longitude')->assertJsonMissingPath('ip');
        $this->postJson('/api/v1/location/device', $data)->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => (float) $request['lat'] === 15.15 && (float) $request['lon'] === 120.58);
    }

    public function test_bad_coordinates_and_provider_failure_have_manual_fallback(): void
    {
        Cache::flush();
        Http::fake(['*' => Http::response([], 503)]);
        $this->postJson('/api/v1/location/device', ['latitude' => 200, 'longitude' => 0])->assertUnprocessable();
        $this->postJson('/api/v1/location/device', ['latitude' => 40, 'longitude' => -74])->assertOk()->assertJsonPath('region', null);
        $this->postJson('/api/v1/location/device', ['latitude' => 14.59, 'longitude' => 120.98])->assertStatus(503)->assertJsonPath('message', 'Location provider is unavailable. Choose your region manually.');
    }

    public function test_failed_source_retains_value_and_marks_it_as_last_verified(): void
    {
        DB::table('money_sources')->insert(['fingerprint' => str_repeat('a', 64), 'name' => 'BSP', 'url' => 'https://www.bsp.gov.ph/', 'cadence' => 'daily', 'status' => 'failed', 'checked_at' => now(), 'next_check_at' => now()->addDay()]);
        DB::table('money_records')->insert(['fingerprint' => str_repeat('b', 64), 'kind' => 'fx', 'record_key' => 'USD', 'period' => '2026-12-11', 'title' => 'USD', 'source_url' => 'https://www.bsp.gov.ph/', 'source_name' => 'BSP', 'checked_at' => now()->subDays(4), 'payload' => json_encode(['kind' => 'fx', 'key' => 'USD', 'period' => '2026-12-11', 'value' => 64, 'source_name' => 'BSP'])]);
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('fx.0.value', 64)->assertJsonPath('fx.0.stale', true)->assertJsonPath('fx.0.source_status', 'failed');
    }

    public function test_money_csv_escapes_formula_titles_and_keeps_numeric_negatives(): void
    {
        DB::table('money_records')->insert(['fingerprint' => str_repeat('c', 64), 'kind' => 'fuel', 'record_key' => 'gasoline', 'period' => '2026-11-24', 'title' => '=HYPERLINK("bad")', 'source_url' => 'https://doe.gov.ph/', 'source_name' => 'DOE', 'checked_at' => now(), 'payload' => json_encode(['value' => -3, 'unit' => 'PHP/liter'])]);
        $csv = $this->get('/exports/money.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(',-3,', $csv);
        $this->assertStringContainsString('https://doe.gov.ph/', $csv);
    }

    public function test_news_prefers_publisher_metadata_over_google_duplicate_and_marks_overdue_checks(): void
    {
        $url = 'https://bitpinas.com/news/bitcoin-test/';
        $key = hash('sha256', $url);
        foreach (['publisher', 'discovery'] as $method) {
            $published = now()->subHours($method === 'publisher' ? 2 : 1)->toIso8601String();
            $row = ['kind' => 'news', 'key' => $key, 'title' => 'Philippine bitcoin market update', 'category' => 'crypto',
                'period' => $published, 'published_at' => $published, 'source_url' => $url,
                'source_name' => $method === 'publisher' ? 'BitPinas headlines' : 'Google News PH crypto'];
            if ($method === 'discovery') {
                $row['retrieval_method'] = 'crawl4ai-google-news';
            }
            DB::table('money_records')->insert(['fingerprint' => hash('sha256', $method), 'kind' => 'news',
                'record_key' => $key, 'period' => $published, 'title' => $row['title'], 'source_url' => $url,
                'source_name' => $row['source_name'], 'checked_at' => now()->utc()->subHours(7), 'payload' => json_encode($row)]);
        }
        $this->getJson('/api/v1/money')->assertOk()->assertJsonCount(1, 'news')->assertJsonPath('news.0.publisher', 'BitPinas')
            ->assertJsonPath('news.0.source_name', 'BitPinas headlines')->assertJsonPath('news.0.stale', true);
    }

    public function test_offline_money_import_preserves_timezones_and_existing_verified_values(): void
    {
        Http::preventStrayRequests();
        $record = ['kind' => 'fx', 'key' => 'USD', 'period' => '2026-12-11', 'title' => 'USD', 'value' => 64,
            'source_name' => 'BSP', 'source_url' => 'https://www.bsp.gov.ph/', 'checked_at' => '2026-12-12T08:30:00+08:00'];
        $source = ['name' => 'BSP', 'url' => 'https://www.bsp.gov.ph/', 'cadence' => 'daily', 'status' => 'ok',
            'checked_at' => $record['checked_at'], 'next_check_at' => '2026-12-13T08:30:00+08:00'];
        $path = tempnam(sys_get_temp_dir(), 'pesolens-import-');
        try {
            file_put_contents($path, json_encode(['records' => [$record], 'sources' => [$source]]));
            $this->artisan('pesolens:import', ['path' => $path])->assertSuccessful();
            $this->assertDatabaseHas('money_records', ['checked_at' => '2026-12-12 00:30:00']);
            $this->assertDatabaseHas('money_sources', ['next_check_at' => '2026-12-13 00:30:00']);

            $record['value'] = 1;
            $source['status'] = 'failed';
            file_put_contents($path, json_encode(['records' => [$record], 'sources' => [$source]]));
            $this->artisan('pesolens:import', ['path' => $path])->assertSuccessful();
            $this->assertDatabaseCount('money_records', 1);
            $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('fx.0.value', 64)->assertJsonPath('fx.0.source_status', 'ok');
            Http::assertNothingSent();
        } finally {
            unlink($path);
        }
    }
}
