<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Illuminate\Support\ServiceProvider;

/**
 * The configuration that Identity needs to boot (it refuses to boot with the second factor on and its `confirm` option off). It is a provider, and
 * the first of the list, so that the Testbench files that PHPStan reads and the test cases boot the same application.
 */
final class TestConfiguration extends ServiceProvider
{
    public function register(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'fortify-options.two-factor-authentication' => ['confirm' => true],
        ]);
    }
}
