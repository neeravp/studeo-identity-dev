<?php

declare(strict_types=1);

use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Support\Facades\Artisan;
use Studeo\IdentityDev\Exceptions\NotPreviewEnvironmentException;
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
        'app.key' => 'base64:preview-app-key',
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
})->with([
    'missing secret' => [['identity-dev.preview.secret' => null]],
    'short secret' => [['identity-dev.preview.secret' => 'too-short']],
    'missing host' => [['identity-dev.preview.host' => null]],
    'wildcard host' => [['identity-dev.preview.host' => '*.playstudeo.in']],
    'multi host' => [['identity-dev.preview.host' => 'a.playstudeo.in,b.playstudeo.in']],
    'blank app key' => [['app.key' => '']],
]);

it('boots in preview with debug off when configured, registers only the preview link command, and never registers sanitize', function () {
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => 'base64:preview-app-key',
        'identity-dev.preview.secret' => str_repeat('s', 40),
        'identity-dev.preview.host' => 'PMCTQUEST.PLAYSTUDEO.IN.',
    ]);

    app()->register(IdentityPreviewServiceProvider::class);

    $commands = array_keys(Artisan::all());
    $gate = app(PreviewGate::class);

    expect(app()->getProviders(IdentityPreviewServiceProvider::class))->toHaveCount(1)
        ->and(app(PreviewConfig::class)->host)->toBe('pmctquest.playstudeo.in')
        ->and($gate->config->host)->toBe('pmctquest.playstudeo.in')
        ->and($commands)->toContain('identity-dev:preview-link')
        ->and($commands)->not->toContain('identity-dev:sanitize');
});
