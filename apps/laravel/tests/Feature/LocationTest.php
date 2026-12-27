<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Authorization', '')->withServerVariables(['REMOTE_ADDR' => '8.8.4.4']);
        Http::preventStrayRequests();
    }

    public function test_automatic_location_is_loaded_sitewide_without_a_toggle(): void
    {
        $this->get('/')->assertOk()->assertSee('assets/location.js');
        $this->get('/location')->assertOk()->assertDontSee('id="auto-location"', false)
            ->assertSee('id="location-region"', false)->assertSee('id="clear-location"', false)
            ->assertSee('IPWhois');
        Http::assertNothingSent();
    }

    public function test_ip_lookup_uses_only_the_visitor_address_and_reuses_the_mapped_place_for_an_hour(): void
    {
        Http::fake(['ipwho.is/*' => Http::response([
            'success' => true, 'country_code' => 'PH', 'region' => 'Camarines Sur', 'city' => 'Naga',
            'ip' => '8.8.4.4', 'latitude' => 13.62, 'longitude' => 123.18,
        ])]);
        $this->postJson('/tools/location/ip', ['ip' => '1.1.1.1'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('region', 'V')
            ->assertJsonPath('city', 'Naga')->assertJsonPath('approximate', true)
            ->assertJsonMissingPath('ip')->assertJsonMissingPath('latitude')->assertJsonMissingPath('longitude');
        $this->travel(59)->minutes();
        $this->postJson('/tools/location/ip')->assertOk()->assertJsonPath('region', 'V');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://ipwho.is/8.8.4.4?'));
        $this->travel(2)->minutes();
        $this->postJson('/tools/location/ip')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_ip_provider_region_designations_map_only_known_philippine_names(): void
    {
        Http::fake(['ipwho.is/*' => Http::response([
            'success' => true, 'country_code' => 'PH', 'region' => 'Calabarzon (Region IV-A)',
        ])]);
        $this->postJson('/tools/location/ip')->assertOk()->assertJsonPath('region', 'IV-A');
        foreach (['Bicol Region (Region V)' => 'V', 'Central Visayas (Region VII)' => 'VII',
            'National Capital Region (NCR)' => 'NCR', 'Caraga (Region XIII)' => 'CARAGA',
            'Unknown (Region V)' => null] as $name => $code) {
            $this->postJson('/tools/location/map', ['country_code' => 'PH', 'region' => $name])
                ->assertOk()->assertJsonPath('region', $code);
        }
    }

    public function test_hosted_lookup_and_limits_follow_the_visitor_across_internal_proxies(): void
    {
        TrustProxies::at(require base_path('bootstrap/trusted-proxies.php'));
        Http::fake(['ipwho.is/*' => Http::response(['success' => true, 'country_code' => 'PH', 'region' => 'Bicol'])]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2']);
        $this->withHeader('X-Forwarded-For', '8.8.4.4, 172.64.1.2, 10.0.0.1')->postJson('/tools/location/ip')
            ->assertOk()->assertJsonPath('region', 'V')->assertHeader('X-RateLimit-Remaining', '4');
        $this->withHeader('X-Forwarded-For', '8.8.4.4, 2606:4700::123, 192.168.0.1')->postJson('/tools/location/ip')
            ->assertOk()->assertHeader('X-RateLimit-Remaining', '3');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://ipwho.is/8.8.4.4?'));
        $this->withHeader('X-Forwarded-For', '1.1.1.1, 172.64.1.2, 10.0.0.1')->postJson('/tools/location/ip')
            ->assertOk()->assertHeader('X-RateLimit-Remaining', '4');
        Http::assertSentCount(2);
    }

    public function test_non_public_addresses_do_not_leave_the_application(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->postJson('/tools/location/ip')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_ip_endpoint_limits_cached_requests_per_visitor_and_leaves_foreign_locations_unset(): void
    {
        Http::fake(['ipwho.is/*' => Http::response(['success' => true, 'country_code' => 'US', 'region' => 'California'])]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/tools/location/ip')->assertOk()->assertJsonPath('region', null);
        }
        $this->postJson('/tools/location/ip')->assertTooManyRequests()->assertHeader('Retry-After');
        $this->withServerVariables(['REMOTE_ADDR' => '2606:4700:4700::1111'])->postJson('/tools/location/ip')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_failed_lookup_waits_five_minutes_before_retrying(): void
    {
        Http::fake(['ipwho.is/*' => Http::sequence()->pushStatus(503)
            ->push(['success' => true, 'country_code' => 'PH', 'region' => 'Central Visayas'])]);
        $this->postJson('/tools/location/ip')->assertStatus(503);
        $this->travel(4)->minutes();
        $this->postJson('/tools/location/ip')->assertTooManyRequests()->assertHeader('Retry-After');
        Http::assertSentCount(1);
        $this->travel(2)->minutes();
        $this->postJson('/tools/location/ip')->assertOk()->assertJsonPath('region', 'VII');
        Http::assertSentCount(2);
    }

    public function test_provider_retry_after_pauses_lookups_across_visitors(): void
    {
        Http::fake(['ipwho.is/*' => Http::response([], 429, ['Retry-After' => '960'])]);
        $this->postJson('/tools/location/ip')->assertTooManyRequests()->assertHeader('Retry-After', '960');
        $this->travel(6)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '1.1.1.1'])->postJson('/tools/location/ip')->assertTooManyRequests();
        Http::assertSentCount(1);
    }

    public function test_shared_daily_budget_stops_provider_calls(): void
    {
        RateLimiter::increment('location:ip:provider', 86400, 900);
        $this->postJson('/tools/location/ip')->assertTooManyRequests()->assertHeader('Retry-After');
        Http::assertNothingSent();
    }
}
