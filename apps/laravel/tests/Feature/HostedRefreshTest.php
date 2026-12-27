<?php

namespace Tests\Feature;

use App\Services\HostedRefresh;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class HostedRefreshTest extends TestCase
{
    public function test_worker_reports_only_the_failure_category(): void
    {
        config(['sahodcheck.hosted_refresh' => true]);
        $this->travelTo(Carbon::parse('2026-12-23 08:17', 'Asia/Manila'));
        Process::fake(['*' => Process::result(output: "private details\nRefresh failed: validation\n", errorOutput: 'sensitive data', exitCode: 1)]);
        $this->artisan('pesolens:hosted-refresh')
            ->expectsOutput('Failed pesolens:refresh --news (validation; retaining prior observations)')
            ->doesntExpectOutputToContain('private details')
            ->doesntExpectOutputToContain('sensitive data')
            ->assertSuccessful();
        $this->assertSame('retrying', (new HostedRefresh)->status()['news']['state']);
    }

    public function test_busy_news_lock_after_worker_restart_preserves_the_direct_retry(): void
    {
        config(['sahodcheck.hosted_refresh' => true]);
        $this->travelTo(Carbon::parse('2026-12-27 14:50:41', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn () => true);
        $results = Cache::get('hosted-refresh-results');
        $results['news']['state'] = 'running';
        $results['news']['last_success'] = '2026-12-27T13:57:32+08:00';
        Cache::forever('hosted-refresh-results', $results);

        // The worker lock expired after 35 minutes, but the news lock lasts 40.
        Process::fake(['*' => Process::result(output: "Refresh failed: busy\n", exitCode: 1)]);
        $this->artisan('pesolens:hosted-refresh')
            ->expectsOutput('Deferred pesolens:refresh --news --direct-news (busy)')
            ->assertSuccessful();
        $this->assertSame('retrying', $refresh->status()['news']['state']);
        $this->assertSame('2026-12-27T13:57:32+08:00', $refresh->status()['news']['last_success']);
        $this->assertSame(1, Cache::get('hosted-refresh-results')['news']['attempts']);
        $this->travel(299)->seconds();
        $refresh->runDue(fn () => $this->fail('Retry before lock cooldown'));
        $this->travel(1)->seconds();
        $refresh->runDue(function ($command) {
            $this->assertSame('pesolens:refresh --news --direct-news', $command);

            return true;
        });
        $this->assertSame('ok', $refresh->status()['news']['state']);
        $this->assertSame(2, Cache::get('hosted-refresh-results')['news']['attempts']);
    }

    public function test_busy_first_attempt_does_not_skip_the_normal_news_pass(): void
    {
        $this->travelTo(Carbon::parse('2026-12-27 14:17', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn ($command) => $command === 'pesolens:refresh --news' ? null : true);
        $this->assertSame('retrying', $refresh->status()['news']['state']);
        $this->travel(5)->minutes();
        $refresh->runDue(function ($command) {
            $this->assertSame('pesolens:refresh --news', $command);

            return false;
        });
        $this->assertSame('retrying', $refresh->status()['news']['state']);
        $this->travel(5)->minutes();
        $refresh->runDue(fn () => false);
        $this->assertSame('failed', $refresh->status()['news']['state']);
    }

    public function test_news_retries_directly_once_and_returns_to_normal_next_slot(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 08:17', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn ($command) => $command !== 'pesolens:refresh --news');
        $this->travel(299)->seconds();
        $refresh->runDue(fn () => $this->fail('Retry before cooldown'));
        $this->travel(1)->seconds();
        $refresh->runDue(function ($command) {
            $this->assertSame('pesolens:refresh --news --direct-news', $command);

            return false;
        });
        $this->assertSame('failed', $refresh->status()['news']['state']);
        $this->travel(6)->minutes();
        $refresh->runDue(fn () => $this->fail('Third attempt in one slot'));
        $this->travelTo(Carbon::parse('2026-12-23 11:17', 'Asia/Manila'));
        $refresh->runDue(fn ($command) => ! str_contains($command, '--direct-news'));
        $this->assertSame('ok', $refresh->status()['news']['state']);
    }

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
            ->assertJsonPath('jobs.news.state', 'retrying')
            ->assertJsonPath('jobs.news.last_success', null)
            ->assertJsonPath('jobs.context.state', 'ok');
        $calls = [];
        $refresh->runDue($run);
        $this->assertSame([], $calls);
        $this->travel(3)->minutes();
        $refresh->runDue($run);
        $this->assertSame(['pesolens:refresh --fuel', 'pesolens:refresh --daily', 'pesolens:refresh --context'], $calls);
        $this->travelTo(Carbon::parse('2026-12-15 08:01', 'Asia/Manila'));
        $calls = [];
        $refresh->runDue($run);
        $this->assertCount(count(HostedRefresh::JOBS), $calls);
        $this->assertSame('2026-12-14T10:30:00+08:00', $refresh->status()['fx']['due']);
    }

    public function test_crypto_retries_once_after_cooldown_and_resets_next_hour(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 19:51:00', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn ($command) => ! str_ends_with($command, '--crypto'));
        $this->travel(299)->seconds();
        $this->getJson('/api/v1/refresh-status')->assertJsonPath('jobs.crypto.state', 'retrying');
        $refresh->runDue(fn () => $this->fail('Retry before cooldown'));
        $this->travel(1)->seconds();
        $refresh->runDue(function ($command) {
            $this->assertSame('pesolens:refresh --crypto', $command);

            return false;
        });
        $this->assertSame('failed', $refresh->status()['crypto']['state']);
        $this->travel(10)->minutes();
        $refresh->runDue(fn () => $this->fail('Third attempt in one slot'));
        $this->travelTo(Carbon::parse('2026-12-13 20:45:00', 'Asia/Manila'));
        $refresh->runDue(fn ($command) => ! str_ends_with($command, '--crypto'));
        $this->assertSame('retrying', $refresh->status()['crypto']['state']);
        $this->travel(5)->minutes();
        $refresh->runDue(fn () => true);
        $this->assertSame('ok', $refresh->status()['crypto']['state']);
        $this->assertSame('2026-12-13T20:50:00+08:00', $refresh->status()['crypto']['last_success']);
    }

    public function test_pre_deployment_crypto_failure_can_retry_only_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-13 19:55:00', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn () => true);
        $results = Cache::get('hosted-refresh-results');
        $results['crypto'] = ['slot' => strtotime($refresh->status()['crypto']['due']), 'state' => 'failed'];
        Cache::forever('hosted-refresh-results', $results);
        $refresh->runDue(fn () => false);
        $this->assertSame(2, Cache::get('hosted-refresh-results')['crypto']['attempts']);
        $this->assertSame('failed', $refresh->status()['crypto']['state']);
    }

    public function test_concurrent_instance_cannot_run_another_scraper(): void
    {
        $lock = Cache::lock('hosted-refresh', 2100);
        $lock->get();
        (new HostedRefresh)->runDue(fn () => $this->fail('Duplicate worker'));
        $lock->release();
        $this->assertSame('pending', (new HostedRefresh)->status()['daily']['state']);
    }

    public function test_daily_sources_retry_after_a_temporary_outage_and_stop_after_two_attempts(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 09:07:00', 'Asia/Manila'));
        $refresh = new HostedRefresh;
        $refresh->runDue(fn ($command) => ! in_array($command, [
            'pesolens:refresh --daily', 'pesolens:refresh --context', 'pesolens:refresh --fuel',
        ], true));
        foreach (['daily', 'context', 'fuel'] as $mode) {
            $this->assertSame('retrying', $refresh->status()[$mode]['state']);
        }
        $this->travel(299)->seconds();
        $refresh->runDue(fn () => $this->fail('Retry before provider cooldown'));
        $this->travel(1)->seconds();
        $calls = [];
        $refresh->runDue(function ($command) use (&$calls) {
            $calls[] = $command;

            return ! str_ends_with($command, '--context');
        });
        $this->assertSame(['pesolens:refresh --fuel', 'pesolens:refresh --daily', 'pesolens:refresh --context'], $calls);
        $this->assertSame('ok', $refresh->status()['daily']['state']);
        $this->assertSame('2026-12-23T09:12:00+08:00', $refresh->status()['daily']['last_success']);
        $this->assertSame('failed', $refresh->status()['context']['state']);
        $this->travel(10)->minutes();
        $refresh->runDue(fn () => $this->fail('Third attempt in one slot'));
        $this->travelTo(Carbon::parse('2026-12-24 09:05:00', 'Asia/Manila'));
        $refresh->runDue(fn () => true);
        $this->assertSame('ok', $refresh->status()['context']['state']);
    }
}
