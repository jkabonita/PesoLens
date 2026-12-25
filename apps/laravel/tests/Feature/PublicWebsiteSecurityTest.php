<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicWebsiteSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Authorization', '');
        Http::preventStrayRequests();
    }

    public function test_every_integration_endpoint_rejects_visitors_before_running_handlers(): void
    {
        foreach (['/api/v1/money', '/api/v1/dashboard', '/api/v1/refresh-status'] as $path) {
            $this->getJson($path)->assertNotFound()->assertExactJson(['message' => 'Not found.'])
                ->assertHeader('Cache-Control', 'no-store, private');
            $this->get($path)->assertNotFound();
        }
        foreach (['ask', 'taxes/calculate', 'location/map', 'location/device'] as $path) {
            $this->postJson('/api/v1/'.$path, [])->assertNotFound();
        }
        Http::assertNothingSent();
    }

    public function test_api_is_disabled_without_a_strong_configured_token_and_never_uses_query_credentials(): void
    {
        foreach (['', 'too-short'] as $token) {
            config(['security.api_token' => $token]);
            $this->withToken($token)->getJson('/api/v1/refresh-status')->assertNotFound();
        }
        $token = str_repeat('server-only-', 6);
        config(['security.api_token' => $token]);
        $this->withToken('invalid')->getJson('/api/v1/refresh-status')->assertNotFound();
        $this->withHeader('Authorization', '')->getJson('/api/v1/refresh-status?token='.$token)->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/refresh-status')->assertOk()->assertJsonStructure(['enabled', 'jobs']);
        $this->withToken($token)->getJson('/api/v1/money')->assertOk()->assertJsonPath('brand', 'PesoLens');
    }

    public function test_public_pages_render_html_without_api_credentials_or_links(): void
    {
        config(['security.api_token' => 'never-embed-this-server-credential-in-any-public-page']);
        $this->artisan('sahod:import')->assertSuccessful();
        foreach (['/', '/about', '/taxes', '/location', '/exchange', '/sources', '/wages'] as $path) {
            $this->get($path, ['Accept' => 'application/json'])->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('name="csrf-token"', false)
                ->assertDontSee('never-embed-this-server-credential-in-any-public-page')
                ->assertDontSee('href="/api/v1/', false)->assertDontSee('app-sidebar')
                ->assertSee('Our sources');
        }
        Http::assertNothingSent();
    }

    public function test_website_tools_enforce_real_csrf_checks_and_preserve_validation(): void
    {
        // Exercise the actual middleware rather than Laravel's unit-test CSRF bypass.
        $this->app['env'] = 'local';
        $token = str_repeat('session-token-', 4);
        foreach (['ask', 'taxes/calculate', 'location/map', 'location/device', 'location/ip'] as $path) {
            $this->postJson('/tools/'.$path, [])->assertStatus(419);
        }
        $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', 'wrong')
            ->postJson('/tools/taxes/calculate', ['gross' => 30000, 'basic' => 30000])->assertStatus(419);
        $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token)
            ->postJson('/tools/taxes/calculate', ['gross' => 30000, 'basic' => 30000])->assertOk()
            ->assertJsonPath('amounts.take_home', 26542.45);
        $this->postJson('/tools/taxes/calculate', ['gross' => -1])->assertUnprocessable();
        $this->postJson('/tools/location/map', ['country_code' => 'PH', 'province' => 'Cebu'])
            ->assertOk()->assertJsonPath('region', 'VII');
        $this->postJson('/tools/ask', ['question' => 'x'])->assertUnprocessable();
        $this->postJson('/tools/location/device', ['latitude' => 200, 'longitude' => 0])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_api_and_website_tools_share_abuse_limits(): void
    {
        $this->withToken(config('security.api_token'));
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/taxes/calculate', ['gross' => 30000, 'basic' => 30000])->assertOk();
        }
        $this->postJson('/api/v1/taxes/calculate', ['gross' => 30000])->assertTooManyRequests();
        $this->postJson('/tools/taxes/calculate', ['gross' => 30000])->assertTooManyRequests();
    }
}
