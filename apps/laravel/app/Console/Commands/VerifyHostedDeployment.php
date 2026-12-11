<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class VerifyHostedDeployment extends Command
{
    protected $signature = 'pesolens:verify-hosted';

    protected $description = 'Verify Python, parsers, live collectors and persisted data on the deployed runtime';

    public function handle(): int
    {
        if ($this->call('pesolens:deploy') !== self::SUCCESS) {
            return self::FAILURE;
        }
        $report = ['started_at' => now()->toIso8601String(), 'status' => 'running', 'checks' => []];
        $path = storage_path('app/private/deployment-verification.json');
        $save = function () use (&$report, $path): void {
            file_put_contents($path.'.tmp', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            rename($path.'.tmp', $path);
        };
        $save();
        foreach ([
            'native_python' => [config('sahodcheck.python'), base_path('../../deploy/wasmer/verify_runtime.py')],
            'python_tests' => [config('sahodcheck.python'), '-m', 'pytest', base_path('../../services/ingestion'), '-q', '-p', 'no:cacheprovider'],
        ] as $name => $command) {
            $result = Process::timeout(180)->run($command);
            $report['checks'][$name] = ['status' => $result->successful() ? 'passed' : 'failed', 'output' => mb_substr(trim($result->output().$result->errorOutput()), 0, 6000)];
            $save();
        }
        foreach ([
            'fx' => ['pesolens:refresh', ['--fx' => true]],
            'news' => ['pesolens:refresh', ['--news' => true]],
            'weekly_money' => ['pesolens:refresh', []],
            'wages' => ['sahod:refresh', []],
            'brandmarks' => ['pesolens:refresh-brandmarks', []],
        ] as $name => [$command, $arguments]) {
            try {
                $exit = Artisan::call($command, $arguments);
                $report['checks'][$name] = ['status' => $exit === self::SUCCESS ? 'passed' : 'failed', 'output' => trim(Artisan::output())];
            } catch (\Throwable $error) {
                report($error);
                $report['checks'][$name] = ['status' => 'failed', 'output' => 'Collector failed; see private runtime logs.'];
            }
            $save();
        }
        $report['database'] = config('database.default');
        $report['records'] = DB::table('money_records')->count();
        $report['sources_checked'] = DB::table('scraper_runs')->count();
        $report['finished_at'] = now()->toIso8601String();
        $failed = collect($report['checks'])->contains(fn ($check) => $check['status'] === 'failed');
        $report['status'] = $failed ? 'failed' : 'passed';
        $save();
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
