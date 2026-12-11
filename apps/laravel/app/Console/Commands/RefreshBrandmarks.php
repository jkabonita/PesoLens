<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class RefreshBrandmarks extends Command
{
    protected $signature = 'pesolens:refresh-brandmarks';

    protected $description = 'Check up to 40 due institution identity images with a seven-day cache';

    public function handle(): int
    {
        $lock = Cache::lock('pesolens-brandmarks', 900);
        if (! $lock->get()) {
            $this->info('An institution image refresh is already running.');

            return self::SUCCESS;
        }
        try {
            $records = storage_path('app/private/brandmark-records.json');
            file_put_contents($records, json_encode(['records' => DB::table('money_records')->whereIn('kind', ['bank_fee', 'institution'])->pluck('payload')->map(fn ($payload) => json_decode($payload, true))->all()], JSON_THROW_ON_ERROR));
            $result = Process::timeout(600)->env(['PYTHONUTF8' => '1'])->run([
                config('sahodcheck.python'), base_path('../../scripts/refresh_brandmarks.py'), '--limit', '40', '--records', $records,
            ]);
            if (! $result->successful()) {
                $this->warn('Institution image refresh failed. Existing verified images retained.');

                return self::FAILURE;
            }
            $this->info(trim($result->output()));

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
