<?php

declare(strict_types=1);

namespace Studeo\IdentityDev;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Studeo\IdentityDev\Console\SanitizeCommand;
use Studeo\IdentityDev\Exceptions\NotLocalEnvironmentException;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\Http\RefuseNonLocalRequest;
use Studeo\IdentityDev\Http\StampPasswordConfirmation;
use Studeo\IdentityDev\Http\ToolbarController;

/**
 * The one place where the development relaxations are switched on. The host registers it by hand, inside a block that runs only in the
 * `local` environment; nothing here is discovered. It refuses to boot in any other environment, and it does nothing in `local` when debug is off.
 */
class IdentityDevServiceProvider extends ServiceProvider
{
    private bool $active = false;

    public function register(): void
    {
        $environment = $this->app->environment();

        if ($environment !== 'local') {
            throw new NotLocalEnvironmentException(is_string($environment) ? $environment : '', static::class);
        }

        $this->active = $this->app->hasDebugModeEnabled();
    }

    public function boot(): void
    {
        if (! $this->active) {
            return;
        }

        $this->app->booted($this->relaxSecondFactorAndEmailVerification(...));
        $this->stampPasswordConfirmation();
        $this->registerToolbar();
        $this->commands([SanitizeCommand::class]);
    }

    /**
     * Appended to the web group and to the API group through the HTTP kernel, which keeps the groups when it rebuilds them. A group that starts its
     * session before this point (the web group always, the API group of a stateful host) has the session when the stamp runs; one that does not is left alone.
     */
    private function stampPasswordConfirmation(): void
    {
        $kernel = $this->app->make(Kernel::class);
        $kernel->appendMiddlewareToGroup('web', StampPasswordConfirmation::class);
        $kernel->appendMiddlewareToGroup('api', StampPasswordConfirmation::class);
    }

    /**
     * The toolbar: its three routes, which refuse any request that is not local before the `web` group starts a session, and the middleware that adds it
     * to the pages of the `web` group, put first so that it also sees the answer of a middleware of the group that refuses (Identity's, for a suspended user).
     */
    private function registerToolbar(): void
    {
        $this->app->make(Router::class)->middleware([RefuseNonLocalRequest::class, 'web'])->prefix('identity-dev')->name('identity-dev.')->group(function (Router $router): void {
            $router->get('users', [ToolbarController::class, 'users'])->name('users');
            $router->post('login', [ToolbarController::class, 'login'])->name('login');
            $router->post('logout', [ToolbarController::class, 'logout'])->name('logout');
        });

        $this->app->make(Kernel::class)->prependMiddlewareToGroup('web', InjectToolbar::class);
    }

    /**
     * Runs after every provider has booted, so that the configuration of the host, whenever it sets a key, is already there and this value wins.
     * Identity reads both keys when a request arrives, so a value set here applies to every request.
     */
    private function relaxSecondFactorAndEmailVerification(): void
    {
        $this->app->make(Repository::class)->set([
            'identity.require_second_factor' => false,
            'identity.require_verified_email' => false,
        ]);
    }
}
