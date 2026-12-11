<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_deployment_seeds_all_data_and_preserves_existing_observations(): void
    {
        $this->artisan('pesolens:deploy')->assertExitCode(0);
        foreach (['wage_rates', 'thresholds', 'cpi_observations', 'research_observations', 'money_records', 'money_sources'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table);
        }
        $count = DB::table('money_records')->count();
        $id = DB::table('money_records')->value('id');
        DB::table('money_records')->where('id', $id)->update(['title' => 'Verified after initial deployment']);
        $this->artisan('pesolens:deploy')->assertExitCode(0);
        $this->assertSame($count, DB::table('money_records')->count());
        $this->assertSame('Verified after initial deployment', DB::table('money_records')->where('id', $id)->value('title'));
        $this->get('/wages')->assertOk();
        $this->get('/api/v1/money')->assertOk();
    }

    public function test_persistent_identity_images_are_served_and_invalid_names_are_rejected(): void
    {
        $directory = sys_get_temp_dir().'/pesolens-identity-'.bin2hex(random_bytes(8));
        mkdir($directory.'/assets', 0750, true);
        $name = str_repeat('a', 20).'.svg';
        file_put_contents($directory.'/assets/'.$name, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        config(['sahodcheck.brandmark_dir' => $directory]);
        try {
            $this->get('/identity/'.$name)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->get('/identity/brandmarks.json')->assertNotFound();
            $this->get('/identity/'.str_repeat('b', 20).'.svg')->assertNotFound();
        } finally {
            unlink($directory.'/assets/'.$name);
            rmdir($directory.'/assets');
            rmdir($directory);
        }
    }
}
