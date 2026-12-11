<?php

declare(strict_types=1);

namespace Studeo\IdentityDev;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Kernel as FoundationKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Studeo\IdentityDev\Console\PreviewLinkCommand;
use Studeo\IdentityDev\Exceptions\NotPreviewEnvironmentException;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\Http\PreviewRequest;
use Studeo\IdentityDev\Http\PreviewUnlockController;
use Studeo\IdentityDev\Http\RelaxIdentityForPreview;
use Studeo\IdentityDev\Http\RequirePreviewGrant;
use Studeo\IdentityDev\Http\RequirePreviewHost;
use Studeo\IdentityDev\Http\ToolbarController;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;

/**
 * Registers client preview mode strictly in the `preview` environment. Never auto-discovered; fails closed when preview secret, host, or app.key
 * are missing or invalid, and never registers the local database sanitising command.
 */
final class IdentityPreviewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->ensurePreviewEnvironment();
        $this->mergePreviewConfig();
    }

    public function boot(): void
    {
        $config = $this->app->make(Repository::class);
        $previewConfig = PreviewConfig::fromArray($config->get('identity-dev.preview'));
        $appKey = $this->resolveAppKey($config);

        if ($this->isInactive($previewConfig, $appKey)) {
            return;
        }

        /** @var PreviewConfig $previewConfig */
        /** @var string $appKey */
        $this->registerActivePreview($previewConfig, $appKey);
    }

    private function ensurePreviewEnvironment(): void
    {
        $environment = $this->app->environment();

        if ($environment !== 'preview') {
            throw new NotPreviewEnvironmentException(is_string($environment) ? $environment : '', self::class);
        }
    }

    private function mergePreviewConfig(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        $config = $this->app->make(Repository::class);
        /** @var array<string, mixed> $defaults */
        $defaults = require __DIR__.'/config/identity-dev.php';
        $existing = $config->get('identity-dev', []);
        $merged = is_array($existing) ? array_replace_recursive($defaults, $existing) : $defaults;

        $config->set('identity-dev', $merged);
    }

    private function resolveAppKey(Repository $config): ?string
    {
        $key = $config->get('app.key');

        return is_string($key) && trim($key) !== '' ? $key : null;
    }

    private function isInactive(?PreviewConfig $previewConfig, ?string $appKey): bool
    {
        return $previewConfig === null || $appKey === null;
    }

    private function registerActivePreview(PreviewConfig $previewConfig, string $appKey): void
    {
        $gate = new PreviewGate($previewConfig, $appKey);

        $this->app->instance(PreviewConfig::class, $previewConfig);
        $this->app->instance(PreviewGate::class, $gate);
        $this->app->instance(PreviewRequest::class, new PreviewRequest($gate));

        EncryptCookies::except([PreviewGate::HTTPS_COOKIE_NAME, PreviewGate::HTTP_COOKIE_NAME]);

        $this->registerPreviewRoutes();
        $this->registerPreviewMiddleware();
        $this->commands([PreviewLinkCommand::class]);
    }

    private function registerPreviewRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $router = $this->app->make(Router::class);

        $this->registerUnlockRoutes($router);
        $this->registerToolbarRoutes($router);
    }

    private function registerUnlockRoutes(Router $router): void
    {
        $router->middleware([RequirePreviewHost::class, 'web'])
            ->prefix('identity-dev')
            ->name('identity-dev.preview.')
            ->group(function (Router $group): void {
                $group->get('unlock', [PreviewUnlockController::class, 'show'])->name('unlock.show');
                $group->post('unlock', [PreviewUnlockController::class, 'store'])->middleware('throttle:5,10')->name('unlock.store');
            });
    }

    private function registerToolbarRoutes(Router $router): void
    {
        $router->middleware([RequirePreviewGrant::class, 'web'])
            ->prefix('identity-dev')
            ->name('identity-dev.')
            ->group(function (Router $group): void {
                $group->get('users', [ToolbarController::class, 'users'])->name('users');
                $group->post('login', [ToolbarController::class, 'login'])->name('login');
                $group->post('logout', [ToolbarController::class, 'logout'])->name('logout');
                $group->post('lock', [PreviewUnlockController::class, 'lock'])->name('preview.lock');
            });
    }

    private function registerPreviewMiddleware(): void
    {
        $kernel = $this->app->make(Kernel::class);

        if (! $kernel instanceof FoundationKernel) {
            return;
        }

        $kernel->prependMiddlewareToGroup('web', RelaxIdentityForPreview::class);
        $kernel->prependMiddlewareToGroup('web', InjectToolbar::class);
        $kernel->prependMiddlewareToGroup('api', RelaxIdentityForPreview::class);
        $kernel->addToMiddlewarePriorityAfter(AuthenticatesSessions::class, RelaxIdentityForPreview::class);
    }
}
