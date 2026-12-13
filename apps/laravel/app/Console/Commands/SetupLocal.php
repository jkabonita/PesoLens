<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SetupLocal extends Command
{
    protected $signature = 'sahod:setup';

    protected $description = 'Prepare local SQLite research demo, preserving an existing application key';

    public function handle(): int
    {
        if (config('database.default') !== 'sqlite' || app()->environment('production')) {
            $this->error('Local setup requires SQLite in a non-production environment.');

            return self::FAILURE;
        }
        if (! config('app.key')) {
            $this->call('key:generate');
        }
        $path = config('database.connections.sqlite.database');
        if ($path !== ':memory:' && ! file_exists($path)) {
            touch($path);
        }

        $result = $this->call('migrate', ['--seed' => true, '--force' => true]);
        if ($result === self::SUCCESS && file_exists(base_path('../../outputs/sahodcheck-2026-12-12/dataset.json'))) {
            $result = $this->call('sahod:explorer');
            if ($result === self::SUCCESS) {
                return $this->call('pesolens:import');
            }
        }

        return $result;
    }
}
