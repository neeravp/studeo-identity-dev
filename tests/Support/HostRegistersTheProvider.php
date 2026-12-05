<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Support;

use Illuminate\Support\ServiceProvider;
use Studeo\IdentityDev\IdentityDevServiceProvider;

/**
 * The application provider of a host as the README shows it: it registers the development provider by hand in `local`, and it sets the two keys itself,
 * once when it registers and once when it boots (it boots after the development provider, which it registered first).
 */
final class HostRegistersTheProvider extends ServiceProvider
{
    public function register(): void
    {
        if ($this->app->environment('local')) {
            $this->app->register(IdentityDevServiceProvider::class);
        }

        $this->requireEverything();
    }

    public function boot(): void
    {
        $this->requireEverything();
    }

    private function requireEverything(): void
    {
        config([
            'identity.require_second_factor' => true,
            'identity.require_verified_email' => true,
        ]);
    }
}
