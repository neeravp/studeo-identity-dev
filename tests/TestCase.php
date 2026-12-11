<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Passkeys\PasskeysServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Studeo\Identity\IdentityServiceProvider;
use Studeo\IdentityDev\Tests\Support\TestConfiguration;
use Studeo\Images\ImagesServiceProvider;

/**
 * An application with Identity and no dev provider: the host of the tests registers the provider itself, as a real host does.
 */
abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            FortifyServiceProvider::class,
            PasskeysServiceProvider::class,
            TestConfiguration::class,
            ImagesServiceProvider::class,
            IdentityServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
    }

    protected function tearDown(): void
    {
        EncryptCookies::flushState();

        parent::tearDown();
    }
}
