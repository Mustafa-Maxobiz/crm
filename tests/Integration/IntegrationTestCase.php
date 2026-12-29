<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (app()->environment() !== 'testing') {
            throw new \RuntimeException('Integration test safety check failed: APP_ENV is not testing.');
        }

        $databaseCheck = \Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS database_name, CURRENT_USER() AS database_user');
        if (config('database.connections.'.config('database.default').'.database') !== 'krayin_crm_integration_test'
            || ($databaseCheck->database_name ?? null) !== 'krayin_crm_integration_test'
            || ! str_starts_with((string) ($databaseCheck->database_user ?? ''), 'crm_integration_test@')) {
            throw new \RuntimeException('Integration test safety check failed: connected database is not krayin_crm_integration_test.');
        }

        if (config('mail.default') !== 'array') {
            throw new \RuntimeException('Integration test safety check failed: mail driver is not array.');
        }

        Http::preventStrayRequests();
        Queue::fake();
    }
}
