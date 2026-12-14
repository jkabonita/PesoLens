<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AskSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 11:00:00');
        config(['sahodcheck.groq_key' => 'test-only', 'sahodcheck.ask.enabled' => true, 'sahodcheck.ask.daily_calls' => 4]);
        DB::table('money_sources')->insert(['name' => 'Source', 'fingerprint' => hash('sha256', 'Source'), 'url' => 'https://www.bsp.gov.ph/',
            'cadence' => 'daily', 'status' => 'ok', 'checked_at' => now('UTC'), 'next_check_at' => now('UTC')->addDay()]);
    }

    private function record(string $kind, string $key, string $period, string $title, array $payload): void
    {
        $data = [...compact('kind', 'key', 'period', 'title'), ...$payload, 'evidence' => 'private raw evidence'];
        DB::table('money_records')->insert(['fingerprint' => hash('sha256', $kind.$key.$period), 'kind' => $kind, 'record_key' => $key,
            'title' => $title, 'period' => $period, 'checked_at' => now('UTC'), 'source_url' => 'https://www.bsp.gov.ph/',
            'source_name' => 'Source', 'payload' => json_encode($data)]);
    }

    private function ask(string $question)
    {
        return $this->postJson('/api/v1/ask', compact('question'))->assertOk();
    }

    public function test_summary_uses_only_current_public_facts_and_refreshes_when_values_change(): void
    {
        Process::fake(['*' => Process::sequence()->push('{"summary":"Inflation was 4%."}')->push('{"summary":"Inflation was 5%."}')]);
        $this->record('economy', 'inflation', '2026-10-01', 'Inflation', ['value' => 3, 'unit' => '%']);
        $this->record('economy', 'inflation', '2026-11-01', 'Inflation', ['value' => 4, 'unit' => '%']);
        $this->record('economy', 'inflation', '2027-01-01', 'Inflation', ['value' => 9, 'unit' => '%']);
        $this->ask('Explain inflation for private@example.com')->assertJsonPath('summary', 'Inflation was 4%.')
            ->assertJsonPath('answers.0.stale', false)->assertJsonPath('answers.0.url', 'https://www.bsp.gov.ph/')->assertDontSee('test-only');
        $this->ask('explain inflation')->assertJsonPath('summary', 'Inflation was 4%.');
        Process::assertRanTimes(fn ($process) => true, 1);
        Process::assertRan(function ($process) {
            $this->assertSame('test-only', $process->environment['GROQ_API_KEY']);
            $this->assertStringNotContainsString('test-only', implode(' ', $process->command));
            $this->assertSame(['language' => 'English', 'task' => 'explain', 'facts' => ['Inflation · November 2026 · 4%.']], json_decode($process->input, true));

            return true;
        });
        $this->record('economy', 'inflation', '2026-12-01', 'Inflation', ['value' => 5, 'unit' => '%']);
        $this->ask('Explain inflation')->assertJsonPath('summary', 'Inflation was 5%.');
        DB::table('money_sources')->update(['status' => 'failed']);
        $this->ask('Explain inflation')->assertJsonPath('summary', null)->assertJsonPath('answers.0.stale', true);
        Process::assertRanTimes(fn ($process) => true, 2);
    }

    public function test_direct_missing_disabled_old_and_news_answers_do_not_spend_tokens(): void
    {
        Process::fake();
        $this->record('fx', 'USD', '2026-12-14', 'USD', ['value' => 64]);
        $this->record('news', 'story', '2026-12-15T02:00:00+00:00', 'USD market news', []);
        $this->record('crypto', 'bitcoin', '2026-12-14T23:00:00+00:00', 'Bitcoin', ['value' => 80000]);
        $this->ask('USD to PHP')->assertJsonPath('summary', null)->assertJsonCount(1, 'answers');
        $this->ask('USD news')->assertJsonPath('answers.0.path', '/news')->assertJsonCount(1, 'answers');
        $this->ask('Explain bitcoin price in USD')->assertJsonCount(1, 'answers')->assertJsonPath('answers.0.stale', true);
        $this->ask('USD forecast')->assertJsonCount(0, 'answers');
        config(['sahodcheck.ask.enabled' => false]);
        $this->ask('Explain USD')->assertJsonCount(1, 'answers');
        config(['sahodcheck.ask.enabled' => true, 'sahodcheck.groq_key' => '']);
        $this->ask('Explain USD')->assertJsonCount(1, 'answers');
        Process::assertNothingRan();
    }

    public function test_provider_outage_and_daily_limit_preserve_cards_and_reset_at_manila_midnight(): void
    {
        config(['sahodcheck.ask.daily_calls' => 1]);
        Process::fake(['*' => Process::result(output: '{"unavailable":true}')]);
        $this->record('fx', 'USD', '2026-12-14', 'USD', ['value' => 64]);
        $this->record('fx', 'EUR', '2026-12-14', 'EUR', ['value' => 70]);
        $this->ask('Explain USD')->assertJsonPath('summary', null)->assertSee('64');
        $this->assertTrue(Cache::has('ask:cooldown'));
        $this->travel(4)->minutes();
        $this->ask('Explain EUR')->assertJsonPath('summary', null)->assertSee('70');
        Process::assertRanTimes(fn ($process) => true, 1);
        $this->travelTo('2026-12-16 00:00:01');
        $this->ask('Explain EUR')->assertJsonCount(1, 'answers');
        Process::assertRanTimes(fn ($process) => true, 2);
    }

    public function test_bad_python_output_falls_back_and_deduplicates_attempts(): void
    {
        Process::fake(['*' => Process::result(output: 'invalid')]);
        $this->record('economy', 'inflation', '2026-11-01', 'Inflation', ['value' => 4, 'unit' => '%']);
        $this->ask('Ano ang implasyon?')->assertJsonPath('summary', null)->assertSee('4%');
        $this->ask('Magkano ang implasyon?')->assertJsonPath('summary', null)->assertSee('4%');
        Process::assertRanTimes(fn ($process) => json_decode($process->input, true)['language'] === 'Filipino', 1);
    }

    public function test_wage_uses_effective_published_rows_and_regional_cpi_stays_separate(): void
    {
        Process::fake();
        $run = DB::table('update_runs')->insertGetId(['status' => 'success', 'started_at' => now()->subHour(), 'finished_at' => now(), 'llm_status' => 'disabled']);
        DB::table('source_checks')->insert(['update_run_id' => $run, 'name' => 'NWPC NCR', 'url' => 'https://nwpc.dole.gov.ph/ncr/', 'status' => 'ok']);
        foreach ([['2026-01-01', '2026-12-15', 450], ['2026-12-15', null, 500], ['2027-01-01', null, 550]] as [$start, $end, $value]) {
            DB::table('wage_rates')->insert(['region' => 'NCR', 'effective_date' => $start, 'end_date' => $end, 'category' => 'General',
                'daily_min_php' => $value, 'daily_max_php' => $value, 'note' => '', 'wage_order' => 'NCR-28', 'source_url' => 'https://nwpc.dole.gov.ph/ncr/']);
        }
        DB::table('cpi_observations')->insert(['region' => 'NCR', 'period' => '2026-11-01', 'value' => 140, 'component' => '0 - ALL ITEMS', 'source_url' => 'https://openstat.psa.gov.ph/']);
        $this->ask('Magkano ang sahod sa NCR?')->assertJsonCount(1, 'answers')->assertJsonPath('answers.0.stale', false)->assertSee('500.00')->assertDontSee('450.00')->assertDontSee('550.00');
        $this->ask('NCR CPI')->assertSee('140 index points')->assertJsonPath('answers.0.path', '/wages?region=NCR');
        $this->ask('minimum wage')->assertJsonCount(0, 'answers');
        $this->ask('2027 NCR wage')->assertJsonCount(0, 'answers');
        Process::assertNothingRan();
    }

    public function test_bank_aliases_separate_customer_types_and_savings_from_fees(): void
    {
        Process::fake();
        $this->record('bank_fee', 'gxi', '2026-10-31', 'G-Xchange, Incorporated (GXI)', ['instapay_personal' => '₱10.00', 'pesonet_personal' => '**', 'instapay_corporate' => 'FREE', 'pesonet_corporate' => '*']);
        $this->ask('GCash fees')->assertSee('10.00')->assertSee('unavailable');
        $this->ask('GCash corporate fees')->assertSee('receiver only')->assertDontSee('10.00');
        $this->ask('GCash savings')->assertJsonCount(0, 'answers');
        Process::assertNothingRan();
    }

    public function test_explicit_month_and_regional_inflation_do_not_fall_back_to_latest_or_national_figures(): void
    {
        Process::fake();
        foreach (['2025-04-01' => 100, '2026-04-01' => 104, '2026-11-01' => 130] as $period => $value) {
            DB::table('cpi_observations')->insert(['region' => 'NCR', 'period' => $period, 'value' => $value, 'component' => '0 - ALL ITEMS', 'source_url' => 'https://openstat.psa.gov.ph/']);
        }
        $this->record('economy', 'inflation', '2026-04-01', 'Inflation', ['value' => 7, 'unit' => '%']);
        $this->record('economy', 'inflation', '2026-11-01', 'Inflation', ['value' => 9, 'unit' => '%']);
        $this->ask('NCR inflation for April 2026')->assertSee('4.00%')->assertSee('April 2026')->assertDontSee('7%');
        $this->ask('NCR inflation for November 2026')->assertJsonCount(0, 'answers');
        $this->ask('Inflation April 2026')->assertSee('7%')->assertDontSee('9%');
        $this->ask('NCR CPI 2026-04')->assertSee('104 index points');
        Process::assertNothingRan();
    }

    public function test_overview_combines_latest_series_and_keeps_the_four_individual_citations(): void
    {
        Process::fake(['*' => Process::result(output: '{"summary":"Inflation was 4%."}')]);
        foreach (['inflation', 'gdp-growth', 'unemployment'] as $key) {
            $this->record('economy', $key, '2026-11-01', $key, ['value' => 4, 'unit' => '%']);
        }
        $this->record('fx', 'USD', '2026-12-14', 'USD', ['value' => 64]);
        $this->record('fx', 'USD', '2026-12-11', 'USD', ['value' => 63]);
        $this->ask('Economic overview')->assertJsonCount(4, 'answers')->assertJsonPath('answers.3.title', '1 USD = ₱64')->assertJsonPath('summary', 'Inflation was 4%.');
        Process::assertRanTimes(fn ($process) => count(json_decode($process->input, true)['facts']) === 4, 1);
    }
}
