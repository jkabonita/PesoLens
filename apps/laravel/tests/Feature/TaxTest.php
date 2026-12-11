<?php

namespace Tests\Feature;

use App\Services\PhilippineTaxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TaxTest extends TestCase
{
    use RefreshDatabase;

    public function test_train_annual_brackets_and_centavo_boundaries(): void
    {
        $service = new PhilippineTaxService;
        foreach ([0 => 0, 250000 => 0, 400000 => 22500, 800000 => 102500, 2000000 => 402500, 8000000 => 2202500, 9000000 => 2552500] as $income => $tax) {
            $this->assertSame($tax * 100, $service->annualTaxCents($income * 100));
        }
        $this->assertSame(0, $service->monthlyTaxCents(2083300));
        $this->assertSame(15, $service->monthlyTaxCents(2083400));
        $this->assertSame(187500, $service->monthlyTaxCents(3333300));
        $this->assertSame(854180, $service->monthlyTaxCents(6666700));
        $this->assertSame(3354180, $service->monthlyTaxCents(16666700));
        $this->assertSame(18354180, $service->monthlyTaxCents(66666700));
    }

    public function test_regular_pay_and_employer_shares_without_network_calls(): void
    {
        Http::preventStrayRequests();
        $this->postJson('/api/v1/taxes/calculate', ['gross' => 30000, 'basic' => 30000])
            ->assertOk()->assertJsonPath('amounts.sss', 1500)->assertJsonPath('amounts.philhealth', 750)
            ->assertJsonPath('amounts.pagibig', 200)->assertJsonPath('amounts.taxable', 27550)
            ->assertJsonPath('amounts.withholding', 1007.55)->assertJsonPath('amounts.take_home', 26542.45)
            ->assertJsonPath('amounts.employer_sss', 3000)->assertJsonPath('amounts.employer_ec', 30);
        Http::assertNothingSent();
    }

    public function test_sss_brackets_and_caps_and_basic_salary_philhealth_basis(): void
    {
        $service = new PhilippineTaxService;
        $low = $service->calculate(['gross' => 5249.99, 'basic' => 5000])['amounts'];
        $next = $service->calculate(['gross' => 5250, 'basic' => 5000])['amounts'];
        $high = $service->calculate(['gross' => 200000, 'basic' => 30000])['amounts'];
        $this->assertEquals(5000, $low['sss_msc']);
        $this->assertEquals(5500, $next['sss_msc']);
        $this->assertEquals(250, $low['philhealth']);
        $this->assertEquals(1750, $high['sss']);
        $this->assertEquals(750, $high['philhealth']);
        $this->assertEquals(3500, $high['employer_sss']);
        $this->assertEquals(30, $high['employer_ec']);
        $ceiling = $service->calculate(['gross' => 200000, 'basic' => 200000])['amounts'];
        $this->assertEquals(2500, $ceiling['philhealth']);
    }

    public function test_pagibig_threshold_benefit_exclusion_and_voluntary_deductions(): void
    {
        $service = new PhilippineTaxService;
        $low = $service->calculate(['gross' => 1500, 'basic' => 1500])['amounts'];
        $above = $service->calculate(['gross' => 1501, 'basic' => 1501])['amounts'];
        $this->assertEquals(15, $low['pagibig']);
        $this->assertEquals(30.02, $above['pagibig']);
        $base = $service->calculate(['gross' => 30000, 'basic' => 30000, 'annual_benefits' => 90000])['amounts'];
        $extra = $service->calculate(['gross' => 30000, 'basic' => 30000, 'annual_benefits' => 100000, 'other_deductions' => 500])['amounts'];
        $this->assertEquals($base['annual_taxable_projection'] + 10000, $extra['annual_taxable_projection']);
        $this->assertEquals($base['withholding'], $extra['withholding']);
        $this->assertEquals($base['take_home'] - 500, $extra['take_home']);
    }

    public function test_invalid_salary_bases_and_exemptions_are_rejected(): void
    {
        foreach ([['gross' => -1, 'basic' => 1], ['gross' => 20000, 'basic' => 30000], ['gross' => 20000, 'basic' => 20000, 'exempt' => 30000], ['gross' => 'bad', 'basic' => 1]] as $input) {
            $this->postJson('/api/v1/taxes/calculate', $input)->assertUnprocessable();
        }
    }
}
