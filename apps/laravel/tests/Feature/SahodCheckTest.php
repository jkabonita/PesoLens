<?php

namespace Tests\Feature;

use App\Services\Affordability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SahodCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('sahod:import')->assertExitCode(0);
    }

    public function test_dashboard_renders_with_provenance(): void
    {
        $this->get('/wages')->assertOk()->assertSee('Your sahod.', false)->assertSee('Official NWPC & PSA data.', false);
    }

    public function test_region_one_tranches_activate_on_their_exact_dates(): void
    {
        foreach (['2026-12-12' => [505, 480], '2026-12-14' => [545, 505], '2027-05-20' => [545, 515]] as $date => $expected) {
            $response = $this->getJson('/api/v1/dashboard?region=I&as_of='.$date)->assertOk();
            $this->assertEquals($expected, array_column($response->json('rates'), 'daily_min_php'));
        }
    }

    public function test_region_two_old_category_expires_when_locality_split_begins(): void
    {
        $response = $this->getJson('/api/v1/dashboard?region=II&as_of=2026-12-16')->assertOk();
        $this->assertCount(2, $response->json('rates'));
        $this->assertNotContains('All sectors', array_column($response->json('rates'), 'category'));
    }

    public function test_all_eighteen_regions_are_available_and_import_is_repeatable(): void
    {
        $this->artisan('sahod:import')->assertExitCode(0);
        $this->assertSame(49, DB::table('wage_rates')->count());
        $this->assertSame(18, DB::table('wage_rates')->distinct()->count('region'));
        $this->assertSame(108, DB::table('thresholds')->count());
    }

    public function test_calculation_uses_explicit_household_and_earner_assumptions(): void
    {
        $result = (new Affordability)->calculate(500, 24000, 36000, 5, 1, 26);
        $this->assertSame(10000.0, $result['monthly_food_php']);
        $this->assertSame(20.0, $result['food_workdays']);
        $this->assertEqualsWithDelta(76.9231, $result['food_income_share_percent'], .0001);
        $this->assertSame(10.0, (new Affordability)->calculate(500, 24000, 36000, 5, 2, 26)['food_workdays']);
    }

    public function test_invalid_scenarios_and_unsupported_history_are_rejected(): void
    {
        foreach (['household=0', 'earners=0', 'paid_days=32', 'region=INVALID', 'as_of=2020-01-01', 'threshold_year=2025'] as $query) {
            $this->getJson('/api/v1/dashboard?'.$query)->assertUnprocessable();
        }
    }

    public function test_missing_threshold_is_not_converted_to_zero(): void
    {
        DB::table('thresholds')->where('region', 'I')->where('kind', 'food')->delete();
        $this->getJson('/api/v1/dashboard?region=I')->assertOk()->assertJsonPath('rates.0.calculation', null);
    }

    public function test_bad_import_keeps_existing_snapshot(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'sahod');
        file_put_contents($path, json_encode(['compiled_as_of' => '2026-12-12', 'rates' => []]));
        try {
            $this->artisan('sahod:import', ['path' => $path])->run();
            $this->fail('Invalid import must be rejected.');
        } catch (ValidationException $e) {
            $this->assertSame(49, DB::table('wage_rates')->count());
        } finally {
            unlink($path);
        }
    }
}
