<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Illuminate\Support\ServiceProvider;

/**
 * Debug on before any other provider registers: the providers of the package register before the environment hook of the test case runs.
 */
final class DebugOnConfiguration extends ServiceProvider
{
    public function register(): void
    {
        config(['app.debug' => true]);
    }
}
