<?php

namespace App\Console\Commands;

use App\Services\HostedRefresh;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class HostedRefreshWorker extends Command
{
    protected $signature = 'pesolens:hosted-refresh {--check : Check worker dependencies without requesting source data}';

    protected $description = 'Catch up on scheduled source checks in the GitHub-backed Render service';

    public function handle(HostedRefresh $refresh): int
    {
        if ($this->option('check')) {
            $python = Process::run([config('sahodcheck.python'), '-c', 'import httpx, bs4, lxml, pdfplumber, feedparser']);
            $lock = Cache::lock('hosted-refresh-check', 30);
            if (! $python->successful() || ! is_writable(storage_path('app/private')) || ! $lock->get()) {
                return self::FAILURE;
            }
            $lock->release();
            $this->info('Refresh worker ready');

            return self::SUCCESS;
        }
        if (! config('sahodcheck.hosted_refresh')) {
            return self::SUCCESS;
        }
        $refresh->runDue(function (string $command): ?bool {
            $this->info('Checking '.$command);
            $reason = 'worker';
            try {
                $result = Process::timeout(1950)->path(base_path())->run([
                    PHP_BINARY, 'artisan', ...explode(' ', $command), '--no-interaction',
                ]);
                if ($result->successful()) {
                    $this->info('Completed '.$command);

                    return true;
                }
                $reason = 'exit '.$result->exitCode();
                if (preg_match('/^Refresh failed: (busy|collector|validation|database|no usable sources)\r?$/m', $result->output(), $match)) {
                    $reason = $match[1];
                    if ($reason === 'busy') {
                        $this->warn('Deferred '.$command.' (busy)');

                        return null;
                    }
                }
            } catch (\Throwable) {
                // Never expose process environment or database errors in logs or the API.
            }
            $this->error('Failed '.$command.' ('.$reason.'; retaining prior observations)');

            return false;
        });

        return self::SUCCESS;
    }
}
