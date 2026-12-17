<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicAnswersTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_match_the_period_sector_and_stage_and_cite_the_publication(): void
    {
        Http::preventStrayRequests();
        foreach ([['2026', 'enacted', 'total', 5e12], ['2026', 'enacted', 'education', 1e12], ['2026', 'enacted', 'health', 5e11], ['2027', 'proposal', 'total', 6e12]] as [$period,$stage,$title,$value]) {
            $key = "$period-$stage-$title";
            $data = ['kind' => 'budget', 'key' => $key, 'value' => $value, 'period' => $period, 'title' => ucfirst($title), 'stage' => $stage, 'fiscal_year' => (int) $period];
            DB::table('money_records')->insert(['fingerprint' => hash('sha256', $key), 'kind' => 'budget', 'record_key' => $key, 'title' => $title, 'period' => $period, 'checked_at' => now()->subDays(11), 'source_url' => "https://www.dbm.gov.ph/$period.pdf", 'source_name' => 'DBM', 'payload' => json_encode($data)]);
        }
        $ask = fn ($q) => $this->postJson('/api/v1/ask', ['question' => $q])->assertOk();
        $ask('Magkano ang pondo sa edukasyon?')->assertJsonCount(1, 'answers')->assertJsonPath('answers.0.url', 'https://www.dbm.gov.ph/2026.pdf')->assertSee('20.0%')->assertSee('Saved record');
        $ask('Health vs education')->assertJsonCount(2, 'answers')->assertJsonPath('answers.0.title', 'Health · Enacted budget · FY 2026');
        $ask('Proposed national budget')->assertJsonCount(1, 'answers')->assertSee('6.000 trillion');
        foreach (['2027 education', '2027 enacted budget', '2025 national budget', 'How much was spent on health?', 'budget forecast', 'what is my salary?'] as $question) {
            $ask($question)->assertJsonCount(0, 'answers');
        }
        $this->postJson('/api/v1/ask', ['question' => str_repeat('a', 181)])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_public_lookup_selects_latest_matching_observation_and_ignores_news(): void
    {
        foreach (['2025-03-01' => 3, '2026-04-01' => 4, '2026-03-01' => 2, '2026-05-01' => 91] as $period => $value) {
            $kind = $value === 91 ? 'news' : 'economy';
            $data = ['kind' => $kind, 'period' => $period, 'title' => 'Headline inflation', 'value' => $value, 'unit' => '% year on year', 'key' => 'inflation'];
            DB::table('money_records')->insert(['fingerprint' => hash('sha256', $period), 'kind' => $kind, 'record_key' => 'inflation', 'title' => 'Inflation', 'period' => $period, 'checked_at' => now(), 'source_url' => 'https://www.bsp.gov.ph/', 'source_name' => 'BSP', 'payload' => json_encode($data)]);
        }
        $this->postJson('/api/v1/ask', ['question' => 'inflation rate'])->assertOk()->assertJsonCount(1, 'answers')->assertSee('4% year on year');
        $this->postJson('/api/v1/ask', ['question' => 'inflation in 2025'])->assertOk()->assertSee('3% year on year');
    }

    public function test_current_peso_rate_defaults_to_usd_and_shows_bulletin_and_answer_timestamps(): void
    {
        $today = now('Asia/Manila')->toDateString();
        $data = ['kind' => 'fx', 'key' => 'USD', 'period' => $today, 'title' => 'USD', 'value' => 58.25, 'country' => 'UNITED STATES'];
        DB::table('money_records')->insert(['fingerprint' => hash('sha256', 'current-usd'), 'kind' => 'fx', 'record_key' => 'USD', 'title' => 'USD', 'period' => $today,
            'checked_at' => now('UTC')->subMinutes(4), 'source_url' => 'https://www.bsp.gov.ph/Statistics/RERB/RERB.xlsx', 'source_name' => 'BSP', 'payload' => json_encode($data)]);

        $this->postJson('/api/v1/ask', ['question' => 'What is the current peso rate to dollar?'])
            ->assertOk()->assertJsonPath('answers.0.title', '1 USD = ₱58.25')
            ->assertSee('0.01716738 USD')->assertSee('PHT')->assertJsonPath('summary', null)
            ->assertJsonStructure(['answered_at']);
    }
}
