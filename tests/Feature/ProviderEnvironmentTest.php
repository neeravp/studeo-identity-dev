<?php

declare(strict_types=1);

use Illuminate\Console\Application as ConsoleApplication;
use Illuminate\Support\Facades\Artisan;
use Studeo\IdentityDev\Exceptions\NotLocalEnvironmentException;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\Http\RefuseNonLocalRequest;
use Studeo\IdentityDev\Http\StampPasswordConfirmation;
use Studeo\IdentityDev\IdentityDevServiceProvider;

/**
 * What the application holds that a provider could add, as names, so that two moments can be compared.
 *
 * @return array<string, mixed>
 */
function registrations(): array
{
    return [
        'routes' => count(app('router')->getRoutes()->getRoutes()),
        'groups' => app('router')->getMiddlewareGroups(),
        'bindings' => array_keys(app()->getBindings()),
        'listeners' => array_keys((fn (): array => $this->listeners)->call(app('events'))),
        'console' => count((array) (new ReflectionClass(ConsoleApplication::class))->getStaticPropertyValue('bootstrappers')),
    ];
}

it('refuses to boot in an environment other than local, with debug on', function (string $environment) {
    app()->instance('env', $environment);
    config(['app.debug' => true]);

    expect(fn () => app()->register(IdentityDevServiceProvider::class))->toThrow(NotLocalEnvironmentException::class);
})->with(['production', 'staging', 'testing', 'Local', 'local-dev', 'locally', '']);

it('refuses to boot in an environment other than local, with debug off', function () {
    app()->instance('env', 'production');
    config(['app.debug' => false]);

    expect(fn () => app()->register(IdentityDevServiceProvider::class))->toThrow(NotLocalEnvironmentException::class);
});

it('names the environment, the one environment it allows and the fix in the refusal', function () {
    app()->instance('env', 'staging');

    $message = null;

    try {
        app()->register(IdentityDevServiceProvider::class);
    } catch (NotLocalEnvironmentException $exception) {
        $message = $exception->getMessage();
    }

    expect($message)->toBeString()
        ->toContain('"staging"')
        ->toContain('"local"')
        ->toContain(IdentityDevServiceProvider::class)
        ->toContain('environment(\'local\')')
        ->toContain('development dependency');
});

it('registers nothing before it refuses', function () {
    $before = registrations();
    app()->instance('env', 'production');

    try {
        app()->register(IdentityDevServiceProvider::class);
    } catch (NotLocalEnvironmentException) {
    }

    expect(registrations())->toBe($before)
        ->and(app()->getProviders(IdentityDevServiceProvider::class))->toBe([]);
});

it('boots in the local environment with debug on and adds to the middleware groups only the stamp and the toolbar, and to the console only the command', function () {
    app()->instance('env', 'local');
    config(['app.debug' => true]);
    $before = registrations();

    app()->register(IdentityDevServiceProvider::class);
    $after = registrations();

    expect(app()->getProviders(IdentityDevServiceProvider::class))->toHaveCount(1)
        ->and($after['groups']['web'])->toBe([InjectToolbar::class, ...$before['groups']['web'], StampPasswordConfirmation::class])
        ->and($after['groups']['api'])->toBe([...$before['groups']['api'], StampPasswordConfirmation::class])
        ->and($after['console'])->toBe($before['console'] + 1)
        ->and($after['routes'])->toBe($before['routes'] + 3)
        ->and([...$after, 'groups' => null, 'console' => null, 'routes' => null])->toBe([...$before, 'groups' => null, 'console' => null, 'routes' => null])
        ->and(array_diff_key($after['groups'], ['web' => 1, 'api' => 1]))->toBe(array_diff_key($before['groups'], ['web' => 1, 'api' => 1]));
});

it('adds three routes in the local environment with debug on, the names and the verbs of the toolbar, behind the refusal of other machines and then the web group', function () {
    app()->instance('env', 'local');
    config(['app.debug' => true]);

    app()->register(IdentityDevServiceProvider::class);
    $routes = array_filter(app('router')->getRoutes()->getRoutes(), fn ($route) => str_starts_with((string) $route->getName(), 'identity-dev.'));
    $byName = array_column(array_map(fn ($route) => ['name' => $route->getName(), 'route' => $route], $routes), 'route', 'name');

    expect(array_keys($byName))->toEqualCanonicalizing(['identity-dev.users', 'identity-dev.login', 'identity-dev.logout'])
        ->and($byName['identity-dev.users']->uri())->toBe('identity-dev/users')
        ->and($byName['identity-dev.login']->uri())->toBe('identity-dev/login')
        ->and($byName['identity-dev.logout']->uri())->toBe('identity-dev/logout')
        ->and($byName['identity-dev.users']->methods())->toBe(['GET', 'HEAD'])
        ->and($byName['identity-dev.login']->methods())->toBe(['POST'])
        ->and($byName['identity-dev.logout']->methods())->toBe(['POST']);

    foreach ($byName as $route) {
        expect(array_slice($route->middleware(), 0, 2))->toBe([RefuseNonLocalRequest::class, 'web']);
    }
});

it('boots and registers nothing in the local environment with debug off, and does not refuse', function () {
    app()->instance('env', 'local');
    config(['app.debug' => false]);
    $before = registrations();

    app()->register(IdentityDevServiceProvider::class);

    expect(app()->getProviders(IdentityDevServiceProvider::class))->toHaveCount(1)
        ->and(registrations())->toBe($before);
});

it('makes the sanitising command known to the console in the local environment with debug on', function () {
    app()->instance('env', 'local');
    config(['app.debug' => true]);

    app()->register(IdentityDevServiceProvider::class);

    expect(array_keys(Artisan::all()))->toContain('identity-dev:sanitize');
});

it('does not make the sanitising command known in the local environment with debug off', function () {
    app()->instance('env', 'local');
    config(['app.debug' => false]);

    app()->register(IdentityDevServiceProvider::class);

    expect(array_keys(Artisan::all()))->not->toContain('identity-dev:sanitize');
});
