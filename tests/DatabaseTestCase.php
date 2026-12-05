<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Laravel\Passkeys\Passkeys;
use ReflectionClass;
use Studeo\Identity\IdentityServiceProvider;
use Studeo\IdentityDev\Testing\InteractsWithIdentity;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUserModel;
use Studeo\IdentityDev\Tests\Support\TestDatabase;

/**
 * A host with real tables (Identity's, the passkeys and a users table) on the database of the suite, for the tests that ask a route. Its base test case uses
 * the test helper, as a host's does; a test relaxes only by calling it.
 */
abstract class DatabaseTestCase extends TestCase
{
    use InteractsWithIdentity;
    use RefreshDatabase;

    protected function defineEnvironment($app): void
    {
        $connection = TestDatabase::connection();
        TestDatabase::assertSafe($connection['host'], $connection['database']);

        $app['config']->set('database.default', TestDatabase::driver());
        $app['config']->set('database.connections.'.TestDatabase::driver(), $connection);
        $app['config']->set('identity.user_model', DevUser::class);
        $app['config']->set('identity.password.uncompromised', false);
        $app['config']->set('identity.default_role', null);
        $app['config']->set('auth.providers.users.model', DevUser::class);
        $app['config']->set('passkeys.user_handle_secret', 'test-user-handle-secret-32-bytes');
        Passkeys::useUserModel(DevUser::class);
    }

    /**
     * Rebuilds every table for a user model with another kind of key. Identity's migrations read the key type of the configured model, so the model is
     * set first. The next test finds its own tables again without help: Postgres rolls the schema change back with the transaction of the test, and MySQL
     * commits it, which makes RefreshDatabase migrate again before the next test.
     *
     * @param  class-string<DevUserModel>  $userModel
     */
    public function rebuildTablesFor(string $userModel): void
    {
        config(['identity.user_model' => $userModel, 'auth.providers.users.model' => $userModel]);
        Passkeys::useUserModel($userModel);

        $this->rebuildTables();
    }

    /**
     * Inside a test `migrate:fresh` answers that it dropped the tables and, on Postgres, drops none; so the tables are dropped by the schema builder and the
     * migrations run on their own.
     */
    private function rebuildTables(): void
    {
        Schema::dropAllTables();

        $this->artisan('migrate', Arr::except($this->migrateFreshUsing(), ['--drop-views', '--drop-types']));
    }

    /**
     * @return array<string, mixed>
     */
    protected function migrateFreshUsing(): array
    {
        $identity = dirname((string) (new ReflectionClass(IdentityServiceProvider::class))->getFileName());

        return [
            '--drop-views' => true,
            ...(TestDatabase::driver() === 'pgsql' ? ['--drop-types' => true] : []),
            '--path' => [
                (string) realpath(__DIR__.'/Fixtures/database/migrations'),
                (string) realpath(Passkeys::migrationPath()),
                (string) realpath($identity.'/database/migrations'),
            ],
            '--realpath' => true,
        ];
    }
}
