<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class PrepareDeployment extends Command
{
    protected $signature = 'pesolens:deploy';

    protected $description = 'Migrate hosted storage and import public data only into an empty database';

    public function handle(): int
    {
        foreach (['app/private', 'framework/sessions', 'framework/views', 'framework/cache/data', 'logs'] as $path) {
            File::ensureDirectoryExists(storage_path($path));
        }
        if ($this->call('migrate', ['--force' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (! DB::table('dataset_versions')->exists() && $this->call('sahod:import') !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (! DB::table('research_observations')->exists() && $this->call('sahod:explorer') !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (! DB::table('money_records')->exists() && $this->call('pesolens:import') !== self::SUCCESS) {
            return self::FAILURE;
        }
        if ($directory = config('sahodcheck.brandmark_dir')) {
            File::ensureDirectoryExists($directory.'/assets');
            foreach (['brandmarks.json', 'brandmark-health.json'] as $file) {
                if (! is_file($directory.'/'.$file)) {
                    File::copy(resource_path('data/'.$file), $directory.'/'.$file);
                }
            }
        }
        $this->info('Deployment data ready; existing observations and source dates preserved.');

        return self::SUCCESS;
    }
}
