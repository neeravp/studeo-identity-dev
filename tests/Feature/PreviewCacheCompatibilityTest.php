<?php

declare(strict_types=1);

use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Routing\RouteCollection;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\PendingCommand;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\Http\PreviewRequest;
use Studeo\IdentityDev\Http\RelaxIdentityForPreview;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Tests\TestCase;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Temporarily applies process environment variables for config file evaluation and restores exact prior state afterwards.
 *
 * @param  array<string, string|null>  $overrides
 */
function withPreviewProcessEnv(array $overrides, callable $callback): void
{
    $previous = [];

    foreach (array_keys($overrides) as $key) {
        $value = getenv($key);
        $previous[$key] = [
            'getenv' => $value === false ? null : $value,
            'env_exists' => array_key_exists($key, $_ENV),
            'env' => $_ENV[$key] ?? null,
            'server_exists' => array_key_exists($key, $_SERVER),
            'server' => $_SERVER[$key] ?? null,
        ];
    }

    try {
        foreach ($overrides as $key => $value) {
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);

                continue;
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        $callback();
    } finally {
        foreach ($previous as $key => $state) {
            if ($state['getenv'] === null) {
                putenv($key);
            } else {
                putenv("{$key}={$state['getenv']}");
            }

            if ($state['env_exists']) {
                $_ENV[$key] = $state['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($state['server_exists']) {
                $_SERVER[$key] = $state['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }
}

it('serializes config/identity-dev.php cleanly through var_export as config:cache requires', function () {
    $secret = str_repeat('x', 40);
    $host = 'preview.example.com';

    withPreviewProcessEnv([
        'IDENTITY_DEV_PREVIEW_SECRET' => $secret,
        'IDENTITY_DEV_PREVIEW_HOST' => $host,
    ], function () use ($secret, $host): void {
        /** @var array<string, mixed> $defaults */
        $defaults = require dirname(__DIR__, 2).'/config/identity-dev.php';
        $exported = var_export($defaults, true);
        /** @var array<string, mixed> $restored */
        $restored = eval('return '.$exported.';');

        expect($restored)->toBe([
            'preview' => [
                'secret' => $secret,
                'host' => $host,
            ],
        ]);
    });
});

it('respects cached configuration and skips re-merging config/identity-dev.php when config is cached', function () {
    withPreviewProcessEnv([
        'IDENTITY_DEV_PREVIEW_SECRET' => str_repeat('m', 40),
        'IDENTITY_DEV_PREVIEW_HOST' => 'preview.example.com',
    ], function (): void {
        app()->instance('env', 'preview');
        app()->instance('config_loaded_from_cache', true);
        config([
            'app.debug' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'identity-dev' => [],
        ]);

        app()->register(IdentityPreviewServiceProvider::class);

        expect(config('identity-dev'))->toBe([])
            ->and(app()->bound(PreviewGate::class))->toBeFalse();
    });
});

it('boots active preview mode from cached configuration without reading environment variables', function () {
    /** @var TestCase $this */
    withPreviewProcessEnv([
        'IDENTITY_DEV_PREVIEW_SECRET' => null,
        'IDENTITY_DEV_PREVIEW_HOST' => null,
    ], function (): void {
        app()->instance('env', 'preview');
        app()->instance('config_loaded_from_cache', true);
        config([
            'app.debug' => false,
            'app.url' => 'https://preview.example.com',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'identity-dev.preview.secret' => str_repeat('c', 40),
            'identity-dev.preview.host' => 'preview.example.com',
        ]);

        app()->register(IdentityPreviewServiceProvider::class);

        expect(app(PreviewConfig::class)->host)->toBe('preview.example.com')
            ->and(app()->bound(PreviewGate::class))->toBeTrue();

        /** @var PendingCommand $command */
        $command = $this->artisan('identity-dev:preview-link', ['--expires' => '1d']);
        $command->assertExitCode(0)
            ->expectsOutputToContain('https://preview.example.com/identity-dev/unlock#grant=');
        unset($command);
    });
});

it('skips re-registering preview routes when routes are cached while keeping bindings, middleware, cookies, and command active', function () {
    app()->instance('env', 'preview');
    app()->instance('routes.cached', true);
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'identity-dev.preview.secret' => str_repeat('r', 40),
        'identity-dev.preview.host' => 'preview.example.com',
    ]);

    $router = app('router');
    $beforeRoutes = count($router->getRoutes()->getRoutes());
    $beforeGroups = $router->getMiddlewareGroups();

    app()->register(IdentityPreviewServiceProvider::class);

    $afterGroups = $router->getMiddlewareGroups();
    $encryptCookies = app(EncryptCookies::class);
    $commands = array_keys(Artisan::all());
    $bootstrappers = (array) (new ReflectionClass(ConsoleApplication::class))->getStaticPropertyValue('bootstrappers');

    expect(count($router->getRoutes()->getRoutes()))->toBe($beforeRoutes)
        ->and(app()->bound(PreviewConfig::class))->toBeTrue()
        ->and(app()->bound(PreviewGate::class))->toBeTrue()
        ->and(app()->bound(PreviewRequest::class))->toBeTrue()
        ->and($encryptCookies->isDisabled(PreviewGate::HTTPS_COOKIE_NAME))->toBeTrue()
        ->and($encryptCookies->isDisabled(PreviewGate::HTTP_COOKIE_NAME))->toBeTrue()
        ->and($afterGroups['web'])->toBe([InjectToolbar::class, RelaxIdentityForPreview::class, ...$beforeGroups['web']])
        ->and($afterGroups['api'])->toBe([RelaxIdentityForPreview::class, ...$beforeGroups['api']])
        ->and($commands)->toContain('identity-dev:preview-link')
        ->and($bootstrappers)->not->toBeEmpty();
});

it('compiles all preview routes cleanly for route:cache and dispatches unlock, guard, and lock requests through CompiledRouteCollection', function () {
    /** @var TestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        app()->instance('env', 'preview');
        config([
            'app.debug' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'identity-dev.preview.secret' => str_repeat('s', 40),
            'identity-dev.preview.host' => 'preview.example.com',
        ]);

        app()->register(IdentityPreviewServiceProvider::class);

        $router = app(Router::class);
        $previewRoutes = new RouteCollection;

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (is_string($name) && str_starts_with($name, 'identity-dev.')) {
                $route->prepareForSerialization();
                $previewRoutes->add($route);
            }
        }

        $previewRoutes->refreshNameLookups();
        $previewRoutes->refreshActionLookups();

        expect(count($previewRoutes->getRoutes()))->toBe(6);

        $compiled = $previewRoutes->compile();
        /** @var array{compiled: array<string, mixed>, attributes: array<string, mixed>} $restored */
        $restored = eval('return '.var_export($compiled, true).';');
        $router->setCompiledRoutes($restored);

        expect($router->getRoutes())->toBeInstanceOf(CompiledRouteCollection::class);

        $this->withSession([]);

        $this->get('http://preview.example.com/identity-dev/unlock')
            ->assertOk()
            ->assertSee('/identity-dev/unlock', false);

        $this->get('http://other.example.com/identity-dev/unlock')
            ->assertNotFound();

        $this->get('http://preview.example.com/identity-dev/users')
            ->assertNotFound();

        $gate = app(PreviewGate::class);
        $linkGrant = $gate->mintLinkGrant(1, $now);

        $unlock = $this->postJson('http://preview.example.com/identity-dev/unlock', [
            'grant' => $linkGrant,
        ], ['X-CSRF-TOKEN' => csrf_token()]);

        $unlock->assertOk()
            ->assertJson(['unlocked' => true]);

        $unlockCookie = $unlock->getCookie(PreviewGate::HTTP_COOKIE_NAME, false);
        expect($unlockCookie)->toBeInstanceOf(Cookie::class);
        /** @var Cookie $unlockCookie */
        expect($unlockCookie->isHttpOnly())->toBeTrue();

        $cookieGrant = $gate->mintCookieGrant($now + 86400);
        $lock = $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTP_COOKIE_NAME, $cookieGrant)
            ->postJson('http://preview.example.com/identity-dev/lock', [], ['X-CSRF-TOKEN' => csrf_token()]);

        $lock->assertOk()
            ->assertJson(['locked' => true]);

        $expiredCookie = $lock->getCookie(PreviewGate::HTTP_COOKIE_NAME, false);
        expect($expiredCookie)->toBeInstanceOf(Cookie::class);
        /** @var Cookie $expiredCookie */
        expect($expiredCookie->getValue())->toBeIn(['', null]);
    } finally {
        Date::setTestNow();
    }
});
