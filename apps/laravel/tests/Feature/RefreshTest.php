<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class RefreshTest extends TestCase
{
    use RefreshDatabase;

    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00', 'Asia/Manila'));
        $this->artisan('sahod:import')->assertExitCode(0);
        $this->temporaryStorage = sys_get_temp_dir().'/sahod-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->temporaryStorage);
        mkdir($this->temporaryStorage.'/app/private/updates/1', 0750, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporaryStorage);
        parent::tearDown();
    }

    private function prepareResult(array $overrides = [], int $id = 1): void
    {
        $data = array_replace([
            'checks' => [['name' => 'PSA cpi', 'url' => 'https://openstat.psa.gov.ph/', 'status' => 'ok', 'message' => 'Fixture test']],
            'thresholds' => [], 'cpi' => [], 'rice' => [], 'wages' => [], 'llm_status' => 'disabled', 'fixture_replay' => false,
        ], $overrides);
        file_put_contents($this->temporaryStorage.'/app/private/updates/'.$id.'/result.json', json_encode($data));
        Process::fake(['*' => Process::result(output: 'Complete', exitCode: 0)]);
    }

    public function test_successful_refresh_updates_statistics_without_changing_wage_rates(): void
    {
        $this->prepareResult(['cpi' => [['region' => 'I', 'component' => '0 - ALL ITEMS', 'period' => '2026-11-01', 'value' => 140, 'source_url' => 'https://openstat.psa.gov.ph/']]]);
        $this->artisan('sahod:refresh')->assertExitCode(0);
        $this->assertSame(140.0, (float) DB::table('cpi_observations')->where('region', 'I')->where('component', '0 - ALL ITEMS')->where('period', '2026-11-01')->value('value'));
        $this->assertSame(49, DB::table('wage_rates')->count());
        $this->assertDatabaseHas('update_runs', ['status' => 'success', 'observations_updated' => 1]);
    }

    public function test_failed_python_process_retains_published_data_and_records_failure(): void
    {
        Process::fake(['*' => Process::result(exitCode: 1)]);
        $this->artisan('sahod:refresh')->assertExitCode(1);
        $this->assertSame(49, DB::table('wage_rates')->count());
        $this->assertSame(3852, DB::table('cpi_observations')->count());
        $this->assertDatabaseHas('update_runs', ['status' => 'failed']);
    }

    public function test_cloud_settings_reach_the_weekly_wage_process(): void
    {
        config(['sahodcheck.crawl4ai' => [
            'CRAWL4AI_ENABLED' => 'true', 'CRAWL4AI_API_KEY' => 'test-only-key',
            'CRAWL4AI_MAX_REQUESTS' => '2', 'CRAWL4AI_TIMEOUT' => '30',
        ]]);
        $this->prepareResult();
        $this->artisan('sahod:refresh')->assertSuccessful();
        Process::assertRan(fn ($process) => $process->environment['CRAWL4AI_API_KEY'] === 'test-only-key'
            && $process->environment['CRAWL4AI_TIMEOUT'] === '30'
            && ! str_contains(implode(' ', $process->command), 'test-only-key'));
    }

    public function test_missing_observation_does_not_erase_a_published_value(): void
    {
        $before = DB::table('cpi_observations')->where('region', 'I')->where('component', '0 - ALL ITEMS')->where('period', '2026-11-01')->value('value');
        $this->prepareResult(['cpi' => [['region' => 'I', 'component' => '0 - ALL ITEMS', 'period' => '2026-11-01', 'value' => null, 'source_url' => 'https://openstat.psa.gov.ph/']]]);
        $this->artisan('sahod:refresh')->assertExitCode(0);
        $this->assertSame($before, DB::table('cpi_observations')->where('region', 'I')->where('component', '0 - ALL ITEMS')->where('period', '2026-11-01')->value('value'));
    }

    public function test_fixture_replay_never_publishes_statistics(): void
    {
        $this->prepareResult(['fixture_replay' => true, 'cpi' => [['region' => 'I', 'component' => '0 - ALL ITEMS', 'period' => '2026-11-01', 'value' => 999, 'source_url' => 'https://openstat.psa.gov.ph/']]]);
        $this->artisan('sahod:refresh')->assertExitCode(0);
        $this->assertNotSame(999.0, (float) DB::table('cpi_observations')->where('region', 'I')->where('component', '0 - ALL ITEMS')->where('period', '2026-11-01')->value('value'));
        $this->assertDatabaseHas('update_runs', ['status' => 'fixture']);
    }

    public function test_wage_changes_are_staged_with_evidence_and_not_self_published(): void
    {
        $this->prepareResult(['wages' => [['region' => 'I', 'source_url' => 'https://nwpc.dole.gov.ph/region-i/', 'fingerprint' => str_repeat('a', 64), 'rates' => [], 'evidence' => 'Changed wage table', 'reason' => 'Review the source']]]);
        $this->artisan('sahod:refresh')->assertExitCode(0);
        $this->assertDatabaseHas('wage_candidates', ['region' => 'I', 'status' => 'pending']);
        $this->assertSame(49, DB::table('wage_rates')->count());
    }

    public function test_food_estimate_requires_a_complete_baseline(): void
    {
        $this->getJson('/api/v1/dashboard?region=I')->assertOk()->assertJsonPath('estimate.baseline_year', 2023);
        DB::table('cpi_observations')->where('region', 'I')->where('component', '01.1 - FOOD')->where('period', '2023-01-01')->delete();
        $this->getJson('/api/v1/dashboard?region=I')->assertOk()->assertJsonPath('estimate', null);
    }

    public function test_csv_export_preserves_sources_and_escapes_formula_cells(): void
    {
        DB::table('wage_rates')->where('region', 'I')->update(['note' => '=HYPERLINK("bad")']);
        $response = $this->get('/exports/regional-data.csv?as_of=2026-12-12')->assertOk();
        $content = $response->streamedContent();
        $this->assertStringContainsString('Source URL', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
    }

    public function test_repeat_live_wage_refresh_within_seven_days_does_not_run_python(): void
    {
        DB::table('update_runs')->insert(['status' => 'success', 'started_at' => now()->subDay(), 'llm_status' => 'disabled']);
        Process::fake();
        $this->artisan('sahod:refresh')->assertExitCode(0);
        Process::assertNothingRan();
        $this->assertSame(1, DB::table('update_runs')->count());
    }

    public function test_force_runs_a_wage_refresh_within_seven_days(): void
    {
        DB::table('update_runs')->insert(['status' => 'success', 'started_at' => now()->subDay(), 'llm_status' => 'disabled']);
        mkdir($this->temporaryStorage.'/app/private/updates/2', 0750, true);
        $this->prepareResult(id: 2);

        $this->artisan('sahod:refresh --force')->assertExitCode(0);

        Process::assertRan(fn ($process) => str_contains(implode(' ', $process->command), 'refresh.py'));
        $this->assertSame(2, DB::table('update_runs')->count());
    }
}
