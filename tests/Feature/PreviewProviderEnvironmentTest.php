<?php

declare(strict_types=1);

use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Studeo\IdentityDev\Exceptions\NotPreviewEnvironmentException;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\Http\RelaxIdentityForPreview;
use Studeo\IdentityDev\Http\RequirePreviewGrant;
use Studeo\IdentityDev\Http\RequirePreviewHost;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;

/**
 * Snapshot of application registrations before and after registering the preview provider.
 *
 * @return array<string, mixed>
 */
function previewRegistrations(): array
{
    return [
        'routes' => count(app('router')->getRoutes()->getRoutes()),
        'groups' => app('router')->getMiddlewareGroups(),
        'bindings' => array_keys(app()->getBindings()),
        'listeners' => array_keys((fn (): array => $this->listeners)->call(app('events'))),
        'console' => count((array) (new ReflectionClass(ConsoleApplication::class))->getStaticPropertyValue('bootstrappers')),
    ];
}

it('refuses to boot the preview provider in any environment other than preview', function (string $environment) {
    app()->instance('env', $environment);
    config(['app.debug' => false]);

    expect(fn () => app()->register(IdentityPreviewServiceProvider::class))
        ->toThrow(NotPreviewEnvironmentException::class);
})->with(['production', 'local', 'testing', 'staging', 'Preview', 'preview-1', '']);

it('names the environment, preview, provider class, and fix in the preview refusal message', function () {
    app()->instance('env', 'production');

    $message = null;

    try {
        app()->register(IdentityPreviewServiceProvider::class);
    } catch (NotPreviewEnvironmentException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->toBeString()
        ->toContain('"production"')
        ->toContain('"preview"')
        ->toContain(IdentityPreviewServiceProvider::class)
        ->toContain("environment('preview')")
        ->toContain('development dependency');
});

it('registers nothing before refusing outside the preview environment', function () {
    $before = previewRegistrations();
    app()->instance('env', 'production');

    try {
        app()->register(IdentityPreviewServiceProvider::class);
    } catch (NotPreviewEnvironmentException) {
    }

    expect(previewRegistrations())->toBe($before)
        ->and(app()->getProviders(IdentityPreviewServiceProvider::class))->toBe([]);
});

it('fails closed and registers nothing in preview when secret, host, or app key is missing or invalid', function (array $override) {
    app()->instance('env', 'preview');
    config(array_merge([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'identity-dev.preview.secret' => str_repeat('z', 40),
        'identity-dev.preview.host' => 'pmctquest.playstudeo.in',
    ], $override));

    $before = previewRegistrations();
    app()->register(IdentityPreviewServiceProvider::class);

    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toHaveCount(1)
        ->and(previewRegistrations())->toBe($before)
        ->and(app()->bound(PreviewConfig::class))->toBeFalse()
        ->and(app()->bound(PreviewGate::class))->toBeFalse()
        ->and(array_keys(Artisan::all()))->not->toContain('identity-dev:preview-link')
        ->and(array_keys(Artisan::all()))->not->toContain('identity-dev:sanitize');

    if (($override['app.key'] ?? null) !== '') {
        $encryptCookies = app(EncryptCookies::class);
        expect($encryptCookies->isDisabled(PreviewGate::HTTPS_COOKIE_NAME))->toBeFalse()
            ->and($encryptCookies->isDisabled(PreviewGate::HTTP_COOKIE_NAME))->toBeFalse();
    }
})->with([
    'missing secret' => [['identity-dev.preview.secret' => null]],
    'short secret' => [['identity-dev.preview.secret' => 'too-short']],
    'missing host' => [['identity-dev.preview.host' => null]],
    'wildcard host' => [['identity-dev.preview.host' => '*.playstudeo.in']],
    'multi host' => [['identity-dev.preview.host' => 'a.playstudeo.in,b.playstudeo.in']],
    'blank app key' => [['app.key' => '']],
]);

it('boots in preview with debug off when configured, registers preview routes and middleware, excludes preview cookies from encryption, and never registers sanitize', function () {
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
        'identity-dev.preview.secret' => str_repeat('s', 40),
        'identity-dev.preview.host' => 'PMCTQUEST.PLAYSTUDEO.IN.',
    ]);

    $before = previewRegistrations();
    app()->register(IdentityPreviewServiceProvider::class);
    $after = previewRegistrations();

    $commands = array_keys(Artisan::all());
    $gate = app(PreviewGate::class);
    $encryptCookies = app(EncryptCookies::class);

    /** @var array<string, Route> $byName */
    $byName = [];
    foreach (app('router')->getRoutes()->getRoutes() as $route) {
        $name = $route->getName();
        if (is_string($name) && str_starts_with($name, 'identity-dev.')) {
            $byName[$name] = $route;
        }
    }

    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toHaveCount(1)
        ->and(app(PreviewConfig::class)->host)->toBe('pmctquest.playstudeo.in')
        ->and($gate->config->host)->toBe('pmctquest.playstudeo.in')
        ->and($commands)->toContain('identity-dev:preview-link')
        ->and($commands)->not->toContain('identity-dev:sanitize')
        ->and($encryptCookies->isDisabled(PreviewGate::HTTPS_COOKIE_NAME))->toBeTrue()
        ->and($encryptCookies->isDisabled(PreviewGate::HTTP_COOKIE_NAME))->toBeTrue()
        ->and($after['groups']['web'])->toBe([InjectToolbar::class, RelaxIdentityForPreview::class, ...$before['groups']['web']])
        ->and($after['groups']['api'])->toBe([RelaxIdentityForPreview::class, ...$before['groups']['api']])
        ->and(array_keys($byName))->toEqualCanonicalizing([
            'identity-dev.preview.unlock.show',
            'identity-dev.preview.unlock.store',
            'identity-dev.preview.lock',
            'identity-dev.users',
            'identity-dev.login',
            'identity-dev.logout',
        ])
        ->and($byName['identity-dev.preview.unlock.show']->uri())->toBe('identity-dev/unlock')
        ->and($byName['identity-dev.preview.unlock.show']->methods())->toBe(['GET', 'HEAD'])
        ->and($byName['identity-dev.preview.unlock.show']->middleware())->toBe([RequirePreviewHost::class, 'web'])
        ->and($byName['identity-dev.preview.unlock.store']->uri())->toBe('identity-dev/unlock')
        ->and($byName['identity-dev.preview.unlock.store']->methods())->toBe(['POST'])
        ->and($byName['identity-dev.preview.unlock.store']->middleware())->toBe([RequirePreviewHost::class, 'web', 'throttle:5,10'])
        ->and($byName['identity-dev.preview.lock']->uri())->toBe('identity-dev/lock')
        ->and($byName['identity-dev.preview.lock']->methods())->toBe(['POST'])
        ->and($byName['identity-dev.preview.lock']->middleware())->toBe([RequirePreviewGrant::class, 'web'])
        ->and($byName['identity-dev.users']->middleware())->toBe([RequirePreviewGrant::class, 'web'])
        ->and($byName['identity-dev.login']->middleware())->toBe([RequirePreviewGrant::class, 'web'])
        ->and($byName['identity-dev.logout']->middleware())->toBe([RequirePreviewGrant::class, 'web']);
});
