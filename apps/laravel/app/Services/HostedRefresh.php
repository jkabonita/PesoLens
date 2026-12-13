<?php

namespace App\Services;

use Cron\CronExpression;
use Illuminate\Support\Facades\Cache;

class HostedRefresh
{
    // A sleeping instance only needs the most recent slot for each feed.
    public const JOBS = [
        'fx' => ['30 10 * * 1-5', 'pesolens:refresh --fx'],
        'crypto' => ['45 * * * *', 'pesolens:refresh --crypto'],
        'news' => ['15 2-23/3 * * *', 'pesolens:refresh --news'],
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
            $status[$mode] = [
                'due' => $slot->format(DATE_ATOM),
                'state' => $current ? $last['state'] : 'pending',
                'last_success' => $last['last_success'] ?? null,
            ];
        }

        return $status;
    }

    public function runDue(callable $run): void
    {
        foreach ($this->status() as $mode => $candidate) {
            if (in_array($candidate['state'], ['ok', 'failed'], true)) {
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
                if (in_array($job['state'], ['ok', 'failed'], true)) {
                    continue;
                }
                $results = Cache::get('hosted-refresh-results', []);
                $results[$mode] = [
                    'slot' => strtotime($job['due']), 'state' => 'running',
                    'last_success' => $job['last_success'],
                ];
                Cache::forever('hosted-refresh-results', $results);
                $success = $run($command);
                $results[$mode]['state'] = $success ? 'ok' : 'failed';
                if ($success) {
                    $results[$mode]['last_success'] = now('Asia/Manila')->toIso8601String();
                }
                Cache::forever('hosted-refresh-results', $results);
            } finally {
                $lock->release();
            }
        }
    }
}
