<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests;

use Studeo\IdentityDev\Tests\Support\DebugOnConfiguration;
use Studeo\IdentityDev\Tests\Support\HostRegistersTheProvider;

/**
 * An application in `local` with debug on whose own provider registers the development provider, so that the order in which the providers boot is the real one.
 */
abstract class BootingHostTestCase extends TestCase
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [DebugOnConfiguration::class, ...parent::getPackageProviders($app), HostRegistersTheProvider::class];
    }

    protected function resolveApplicationCore($app): void
    {
        parent::resolveApplicationCore($app);

        $app->detectEnvironment(static fn (): string => 'local');
    }
}
