<?php

namespace App\Services;

use Cron\CronExpression;
use Illuminate\Support\Facades\Cache;

class HostedRefresh
{
    private const RETRY_SECONDS = 300;

    // A sleeping instance only needs the most recent slot for each feed.
    public const JOBS = [
        'fx' => ['30 10 * * 1-5', 'pesolens:refresh --fx'],
        'crypto' => ['45 * * * *', 'pesolens:refresh --crypto'],
        'news' => ['15 2-23/3 * * *', 'pesolens:refresh --news'],
        'fuel' => ['5 9 * * *', 'pesolens:refresh --fuel'],
        'daily' => ['5 9 * * *', 'pesolens:refresh --daily'],
        'context' => ['5 9 * * *', 'pesolens:refresh --context'],
        'weekly' => ['0 8 * * 2', 'sahod:refresh'],
    ];

    public function status(): array
    {
        $now = now('Asia/Manila');
        $results = Cache::get('hosted-refresh-results', []);
        $status = [];
        foreach (self::JOBS as $mode => [$cron]) {
            $slot = (new CronExpression($cron))->getPreviousRunDate($now, 0, true, 'Asia/Manila');
            $last = $results[$mode] ?? [];
            $current = ($last['slot'] ?? 0) >= $slot->getTimestamp();
            $state = $current ? $last['state'] : 'pending';
            // A failed feed can recover after the provider cooldown. Older workers only stored the slot.
            if ($state === 'failed' && ($last['attempts'] ?? 1) < 2) {
                $retryAt = ($last['failed_at'] ?? $last['slot']) + self::RETRY_SECONDS;
                $state = $now->getTimestamp() < $retryAt ? 'retrying' : 'pending';
            }
            $status[$mode] = [
                'due' => $slot->format(DATE_ATOM),
                'state' => $state,
                'last_success' => $last['last_success'] ?? null,
            ];
        }

        return $status;
    }

    /**
     * @param  callable(string): ?bool  $run  Returns null if a busy lock prevented execution.
     */
    public function runDue(callable $run): void
    {
        foreach ($this->status() as $mode => $candidate) {
            if (! in_array($candidate['state'], ['pending', 'running'], true)) {
                continue;
            }
            $command = self::JOBS[$mode][1];
            // Serialize memory-intensive Python tasks across overlapping Render instances.
            $lock = Cache::lock('hosted-refresh', 2100);
            if (! $lock->get()) {
                return;
            }
            try {
                $job = $this->status()[$mode];
                if (! in_array($job['state'], ['pending', 'running'], true)) {
                    continue;
                }
                $results = Cache::get('hosted-refresh-results', []);
                $slot = strtotime($job['due']);
                $previous = $results[$mode] ?? [];
                $results[$mode] = [
                    'slot' => $slot, 'state' => 'running',
                    'attempts' => ($previous['slot'] ?? null) === $slot ? ($previous['attempts'] ?? 1) + 1 : 1,
                    'last_success' => $job['last_success'],
                ];
                Cache::forever('hosted-refresh-results', $results);
                if ($mode === 'news' && $results[$mode]['attempts'] > 1) {
                    // The first pass may have cached the same failed response for 150 minutes.
                    $command .= ' --direct-news';
                }
                $success = $run($command);
                if ($success === null) {
                    // After a restart the feed lock can outlive the worker lock by five minutes.
                    // Keep the cooldown, but only count attempts that actually ran.
                    $results[$mode]['attempts']--;
                }
                $results[$mode]['state'] = $success ? 'ok' : 'failed';
                if ($success) {
                    $results[$mode]['last_success'] = now('Asia/Manila')->toIso8601String();
                } else {
                    $results[$mode]['failed_at'] = now()->getTimestamp();
                }
                Cache::forever('hosted-refresh-results', $results);
            } finally {
                $lock->release();
            }
        }
    }
}
