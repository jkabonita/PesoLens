<?php

namespace Tests\Feature;

use App\Services\HostedRefresh;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HostedRefreshTest extends TestCase
{
    public function test_missed_windows_are_coalesced_and_weekends_keep_friday_fx(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 09:03:11', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $run = function ($command) use (&$calls) {
            $calls[] = $command;

            return ! str_ends_with($command, '--news');
        };
        $refresh->runDue($run);
        $this->getJson('/api/v1/refresh-status')->assertOk()
            ->assertJsonPath('jobs.fx.due', '2026-12-11T10:30:00+08:00')
            ->assertJsonPath('jobs.news.state', 'failed')
            ->assertJsonPath('jobs.news.last_success', null)
            ->assertJsonPath('jobs.context.state', 'ok');
        $calls = [];
        $refresh->runDue($run);
        $this->assertSame([], $calls);
        $this->travel(3)->minutes();
        $refresh->runDue($run);
        $this->assertSame(['pesolens:refresh --daily', 'pesolens:refresh --context'], $calls);
        $this->travelTo(Carbon::parse('2026-12-15 08:01', 'Asia/Manila'));
        $calls = [];
        $refresh->runDue($run);
        $this->assertCount(count(HostedRefresh::JOBS), $calls);
        $this->assertSame('2026-12-14T10:30:00+08:00', $refresh->status()['fx']['due']);
    }

    public function test_concurrent_instance_cannot_run_another_scraper(): void
    {
        $lock = Cache::lock('hosted-refresh', 2100);
        $lock->get();
        (new HostedRefresh)->runDue(fn () => $this->fail('Duplicate worker'));
        $lock->release();
        $this->assertSame('pending', (new HostedRefresh)->status()['daily']['state']);
    }
}
