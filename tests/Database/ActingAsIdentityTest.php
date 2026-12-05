<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Studeo\IdentityDev\IdentityDevServiceProvider;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    $this->withoutMiddleware(PreventRequestForgery::class);
});

/**
 * Two users that Identity restricts, each by a different gate.
 *
 * @return array<string, array{Closure(): DevUser, int, string}>
 */
function gatesOfIdentity(): array
{
    return [
        'the second factor' => [fn () => RestrictionProbe::administrator(), 428, 'two_factor_required'],
        'the verified email' => [fn () => RestrictionProbe::unverified(), 428, 'email_verification_required'],
    ];
}

it('lets a plain actingAs meet the restriction', function (Closure $user, int $status, string $code) {
    /** @var DatabaseTestCase $this */
    $response = RestrictionProbe::ask($this, $user());

    expect($response->getStatusCode())->toBe($status)
        ->and($response->json('code'))->toBe($code);
})->with(gatesOfIdentity());

it('passes the restriction with actingAsIdentity', function (Closure $user) {
    /** @var DatabaseTestCase $this */
    $response = $this->actingAsIdentity($user())->getJson('/api/identity/sessions');

    expect($response->getStatusCode())->not->toBe(428);
})->with([
    'the second factor' => [fn () => RestrictionProbe::administrator()],
    'the verified email' => [fn () => RestrictionProbe::unverified()],
]);

it('asks for the password again after a plain actingAs on the routes that change a credential', function () {
    /** @var DatabaseTestCase $this */
    config(['identity.require_second_factor' => false]);

    $response = $this->actingAs(RestrictionProbe::administrator())->putJson('/user/password', []);

    expect($response->getStatusCode())->toBe(423);
});

it('passes the password confirmation with actingAsIdentity on the web group and on the API', function (string $method, string $uri) {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();

    $response = $this->actingAsIdentity(RestrictionProbe::administrator())->{$method}($uri, []);

    expect($response->getStatusCode())->toBe(422);
})->with([
    'the password of the web group' => ['putJson', '/user/password'],
    'the roles of the API' => ['postJson', '/api/identity/admin/roles'],
]);

it('signs the user in on the guard of Fortify and returns the test', function () {
    /** @var DatabaseTestCase $this */
    $user = RestrictionProbe::administrator();

    $returned = $this->actingAsIdentity($user);

    expect($returned)->toBe($this)
        ->and(Auth::getDefaultDriver())->toBe(config('fortify.guard'))
        ->and(Auth::guard((string) config('fortify.guard'))->user()?->getAuthIdentifier())->toBe($user->getAuthIdentifier());
});

it('signs the user in on the guard that the test names', function () {
    /** @var DatabaseTestCase $this */
    config(['auth.guards.other' => ['driver' => 'session', 'provider' => 'users']]);
    $user = RestrictionProbe::administrator();

    $this->actingAsIdentity($user, 'other');

    expect(Auth::getDefaultDriver())->toBe('other')
        ->and(Auth::guard('other')->user()?->getAuthIdentifier())->toBe($user->getAuthIdentifier());
});

it('still answers 423 to a request that has no session on the API, as a token client would be', function () {
    /** @var DatabaseTestCase $this */
    $response = $this->actingAsIdentity(RestrictionProbe::administrator(), (string) config('fortify.guard'))->putJson('/api/identity/username', []);

    expect($response->getStatusCode())->toBe(423);
});

it('relaxes the restrictions of this test only and leaves the configuration of the host as it was', function () {
    /** @var DatabaseTestCase $this */
    expect(config('identity.require_second_factor'))->not->toBeFalse()
        ->and(config('identity.require_verified_email'))->toBeTrue();

    $this->actingAsIdentity(RestrictionProbe::administrator());

    expect(config('identity.require_second_factor'))->toBeFalse()
        ->and(config('identity.require_verified_email'))->toBeFalse();
});

it('does not need the provider and does not relax anything else', function () {
    /** @var DatabaseTestCase $this */
    $this->actingAsIdentity(RestrictionProbe::administrator());

    expect(app()->getProviders(IdentityDevServiceProvider::class))->toBeEmpty()
        ->and(app()->environment())->toBe('testing');
});
