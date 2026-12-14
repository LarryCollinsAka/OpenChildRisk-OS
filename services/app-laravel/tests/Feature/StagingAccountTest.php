<?php

namespace Tests\Feature;

use Database\Seeders\UserSeeder;
use Tests\TestCase;

class StagingAccountTest extends TestCase
{
    public function test_default_seeding_skips_known_users_even_with_local_opt_in_outside_local_environments(): void
    {
        $previous = getenv('OCR_ALLOW_LOCAL_USERS');
        try {
            foreach (['production', 'staging', 'testing', 'local'] as $environment) {
                $this->app['env'] = $environment;
                putenv(in_array($environment, ['local', 'testing'], true)
                    ? 'OCR_ALLOW_LOCAL_USERS' : 'OCR_ALLOW_LOCAL_USERS=1');
                $this->artisan('db:seed', ['--class' => UserSeeder::class, '--force' => true])
                    ->expectsOutput('Local fixture accounts skipped.')
                    ->assertSuccessful();
            }
        } finally {
            putenv($previous === false ? 'OCR_ALLOW_LOCAL_USERS' : 'OCR_ALLOW_LOCAL_USERS='.$previous);
        }
    }

    public function test_provisioning_refuses_non_staging_even_with_explicit_authorization(): void
    {
        $this->artisan('staging:provision-operator', ['--authorize' => true])->assertFailed();
    }
}
