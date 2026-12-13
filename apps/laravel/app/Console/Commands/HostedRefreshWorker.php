<?php

namespace App\Console\Commands;

use App\Services\HostedRefresh;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class HostedRefreshWorker extends Command
{
    protected $signature = 'pesolens:hosted-refresh';

    protected $description = 'Catch up on scheduled source checks in the GitLab-backed Render service';

    public function handle(HostedRefresh $refresh): int
    {
        if (! config('sahodcheck.hosted_refresh')) {
            return self::SUCCESS;
        }
        $refresh->runDue(function (string $command) {
            $this->info('Checking '.$command);
            try {
                $result = Process::timeout(1950)->path(base_path())->run([
                    PHP_BINARY, 'artisan', ...explode(' ', $command), '--no-interaction',
                ]);
                if ($result->successful()) {
                    $this->info('Completed '.$command);

                    return true;
                }
            } catch (\Throwable) {
                // Never expose process environment or database errors in logs or the API.
            }
            $this->error('Failed '.$command.' (retaining prior observations)');

            return false;
        });

        return self::SUCCESS;
    }
}
