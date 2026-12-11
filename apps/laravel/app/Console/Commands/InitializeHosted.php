<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InitializeHosted extends Command
{
    protected $signature = 'pesolens:initialize';

    protected $description = 'Apply migrations and seed missing hosted datasets without replacing published records';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Hosted initialization requires PostgreSQL. Use sahod:setup for local SQLite.');

            return self::FAILURE;
        }
        $direct = DB::connection('pgsql_direct');
        $direct->statement('SET lock_timeout TO \'60s\'');
        $direct->select('SELECT pg_advisory_lock(736287104)');
        try {
            if ($this->call('migrate', ['--database' => 'pgsql_direct', '--force' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            foreach (['wage_rates' => 'sahod:import', 'research_observations' => 'sahod:explorer', 'money_records' => 'pesolens:import'] as $table => $command) {
                if (! DB::table($table)->exists() && $this->call($command) !== self::SUCCESS) {
                    return self::FAILURE;
                }
            }
            $this->info('Hosted datasets ready; existing published records retained.');

            return self::SUCCESS;
        } finally {
            $direct->select('SELECT pg_advisory_unlock(736287104)');
        }
    }
}
