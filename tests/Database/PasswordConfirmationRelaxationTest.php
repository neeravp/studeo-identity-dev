<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Testing\TestResponse;
use Studeo\Identity\Http\Middleware\ConfirmPasswordInSession;
use Studeo\IdentityDev\Http\StampPasswordConfirmation;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['identity.require_second_factor' => false]);
    $this->withoutMiddleware(PreventRequestForgery::class);
});

/**
 * The three routes that change a credential or a role: Identity's username on the API, its password on the web group, and the creation of a role on the API.
 *
 * @return array<string, Closure(DatabaseTestCase): TestResponse<Response>>
 */
function confirmedRoutes(): array
{
    return [
        'the username of the API' => fn (DatabaseTestCase $test) => $test->actingAs(RestrictionProbe::administrator(), (string) config('fortify.guard'))->putJson('/api/identity/username', []),
        'the password of the web group' => fn (DatabaseTestCase $test) => $test->actingAs(RestrictionProbe::administrator())->putJson('/user/password', []),
        'the roles of the API' => fn (DatabaseTestCase $test) => $test->actingAs(RestrictionProbe::administrator(), (string) config('fortify.guard'))->postJson('/api/identity/admin/roles', []),
    ];
}

it('asks for the password again on the routes that change a credential or a role when the provider is not registered', function (Closure $ask) {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();

    expect($ask($this)->getStatusCode())->toBe(423);
})->with(confirmedRoutes());

it('lets a request through the confirmation on those routes when the provider is registered in local with debug on', function (Closure $ask) {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    RestrictionProbe::registerInLocal();

    expect($ask($this)->getStatusCode())->toBe(422);
})->with(confirmedRoutes());

it('replaces a confirmation that has expired', function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    RestrictionProbe::registerInLocal();
    $expired = now()->unix() - 100000;

    $response = $this->withSession(['auth.password_confirmed_at' => $expired])
        ->actingAs(RestrictionProbe::administrator())
        ->putJson('/user/password', []);

    expect($response->getStatusCode())->toBe(422)
        ->and(session('auth.password_confirmed_at'))->toBeGreaterThan($expired);
});

it('answers a request without a session on the API as before, with 423', function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::registerInLocal();

    $response = $this->actingAs(RestrictionProbe::administrator(), (string) config('fortify.guard'))->putJson('/api/identity/username', []);

    expect($response->getStatusCode())->toBe(423)
        ->and($response->json('message'))->toBe('Password confirmation needs a session.');
});

it('leaves the confirmation in force in local with debug off', function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    RestrictionProbe::registerInLocal(debug: false);

    expect($this->actingAs(RestrictionProbe::administrator())->putJson('/user/password', [])->getStatusCode())->toBe(423);
});

it('runs the stamp after the session starts and before the confirmation, on a web route and on an API route', function (string $name) {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    RestrictionProbe::registerInLocal();
    $this->actingAs(RestrictionProbe::administrator())->putJson('/user/password', []);
    $router = app(Router::class);
    $route = $router->getRoutes()->getByName($name) ?? throw new RuntimeException("No route named [{$name}].");

    $stack = array_flip(array_map(fn ($middleware) => is_string($middleware) ? explode(':', $middleware)[0] : '', $router->gatherRouteMiddleware($route)));
    $session = $stack[StartSession::class] ?? throw new RuntimeException('The route does not start a session.');
    $confirmation = $stack[RequirePassword::class] ?? $stack[ConfirmPasswordInSession::class] ?? throw new RuntimeException('The route does not ask for a confirmation.');

    expect($stack[StampPasswordConfirmation::class])->toBeGreaterThan($session)->toBeLessThan($confirmation);
})->with(['user-password.update', 'identity.username.update']);
