<?php

namespace Tests\Feature;

use App\Services\SectionContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SectionContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_is_scoped_escaped_and_available_in_api(): void
    {
        $row = ['kind' => 'source_context', 'key' => 'bir', 'period' => 'current', 'title' => '<script>unsafe</script>',
            'source_name' => 'BIR context', 'source_url' => 'https://www.bir.gov.ph/', 'sections' => ['taxes'],
            'links' => [['title' => 'Tax guidance', 'url' => 'https://www.bir.gov.ph/tax']], 'description' => 'Publisher context'];
        SectionContext::validateRecord($row);
        DB::table('money_records')->insert(['fingerprint' => hash('sha256', 'context'), 'kind' => 'source_context',
            'record_key' => 'bir', 'period' => 'current', 'title' => $row['title'], 'source_url' => $row['source_url'],
            'source_name' => $row['source_name'], 'payload' => json_encode($row), 'checked_at' => now('UTC')]);
        $this->get('/taxes')->assertOk()->assertSee('Tax guidance')->assertSee('&lt;script&gt;unsafe&lt;/script&gt;', false)->assertDontSee('<script>unsafe</script>', false);
        $this->get('/crypto')->assertOk()->assertDontSee('Tax guidance');
        $this->getJson('/api/v1/money')->assertOk()->assertJsonPath('section_context.0.key', 'bir')->assertJsonPath('section_context.0.stale', false);
        DB::table('money_records')->update(['checked_at' => now('UTC')->subHours(49)]);
        $this->getJson('/api/v1/money')->assertJsonPath('section_context.0.stale', true);
        $this->get('/taxes')->assertSee('Last saved links. Check overdue or unavailable');
    }

    public function test_context_rejects_links_outside_the_registered_source(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SectionContext::validateRecord([
            'source_url' => 'https://www.bir.gov.ph/', 'sections' => ['taxes'], 'description' => '',
            'links' => [['title' => 'Tax guidance', 'url' => 'https://unregistered.example/tax']],
        ]);
    }

    public function test_related_reporting_is_scoped_to_the_section(): void
    {
        $row = ['kind' => 'news', 'key' => 'story', 'title' => 'BIR publishes tax guidance', 'category' => 'taxes',
            'source_name' => 'PNA headlines', 'source_url' => 'https://www.pna.gov.ph/articles/1', 'published_at' => null];
        DB::table('money_records')->insert(['fingerprint' => hash('sha256', 'story'), 'kind' => 'news',
            'record_key' => 'story', 'period' => '', 'title' => $row['title'], 'source_url' => $row['source_url'],
            'source_name' => $row['source_name'], 'payload' => json_encode($row), 'checked_at' => now('UTC')->subHours(7)]);
        $this->get('/taxes')->assertOk()->assertSee($row['title'])->assertSee('Last retained headline');
        $this->get('/exchange')->assertOk()->assertDontSee($row['title']);
    }
}
