<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Existing integration contract tests exercise the API as a trusted server.
        config(['security.api_token' => str_repeat('test-only-', 8)]);
        $this->withToken(config('security.api_token'));
    }

    public function createApplication()
    {
        // Hosted runners inherit real connection variables in both PHP superglobals.
        // Set every source before Laravel boots, including when config was cached.
        foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            'DB_URL' => '', 'DATABASE_URL' => '', 'DATABASE_URL_UNPOOLED' => '',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/pesolens-test-config-'.getmypid().'.php'] as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $_SERVER[$key] = $value;
        }
        $app = parent::createApplication();
        if (! $app->environment('testing') || $app['config']->get('database.default') !== 'sqlite'
            || $app['config']->get('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Refusing to run database tests outside isolated in-memory SQLite.');
        }

        return $app;
    }
}
