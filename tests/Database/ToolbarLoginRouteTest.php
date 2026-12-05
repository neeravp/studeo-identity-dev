<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Studeo\IdentityDev\Support\ReservedUsers;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['identity.require_second_factor' => false]);
    RestrictionProbe::registerInLocal();
    $this->withSession([]);
});

/**
 * A sign-in with the token that the framework checks, as the toolbar sends it.
 *
 * @return TestResponse<Response>
 */
function toolbarSignIn(DatabaseTestCase $test, string $who): TestResponse
{
    return $test->postJson('/identity-dev/login', ['who' => $who], ['X-CSRF-TOKEN' => csrf_token()]);
}

function toolbarGuard(): string
{
    return (string) config('fortify.guard');
}

it('signs the visitor in as the seeded user whose local part it is given', function () {
    /** @var DatabaseTestCase $this */
    $owner = ToolbarProbe::user('owner@identity-dev.test');
    ToolbarProbe::user('user@identity-dev.test');

    toolbarSignIn($this, 'owner')->assertOk()->assertJson(['who' => 'owner']);

    $this->assertAuthenticatedAs($owner, toolbarGuard());
});

it('signs in as a user that a sanitised copy holds under the address of its key', function () {
    /** @var DatabaseTestCase $this */
    $user = ToolbarProbe::user($address = '4711@identity-dev.test');

    toolbarSignIn($this, '4711')->assertOk();

    $this->assertAuthenticatedAs($user, toolbarGuard());
    expect(Auth::guard(toolbarGuard())->user()?->getAttribute('email'))->toBe($address);
});

it('goes through the guard of Fortify, so that the Login event fires with that guard', function () {
    /** @var DatabaseTestCase $this */
    Event::fake([Login::class]);
    $user = ToolbarProbe::user('owner@identity-dev.test');

    toolbarSignIn($this, 'owner')->assertOk();

    Event::assertDispatched(Login::class, fn (Login $event): bool => $event->guard === toolbarGuard() && $event->user->is($user));
});

it('uses the guard that fortify names, not the default one', function () {
    /** @var DatabaseTestCase $this */
    config(['auth.guards.other' => ['driver' => 'session', 'provider' => 'users'], 'fortify.guard' => 'other']);
    $user = ToolbarProbe::user('owner@identity-dev.test');

    toolbarSignIn($this, 'owner')->assertOk();

    $this->assertAuthenticatedAs($user, 'other');
    $this->assertGuest('web');
});

it('regenerates the session when it signs in', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('owner@identity-dev.test');
    $before = session()->getId();

    toolbarSignIn($this, 'owner')->assertOk();

    expect(session()->getId())->not->toBe($before);
});

it('changes from one seeded user to another in the same session', function () {
    /** @var DatabaseTestCase $this */
    $owner = ToolbarProbe::user('owner@identity-dev.test');
    $user = ToolbarProbe::user('user@identity-dev.test');

    toolbarSignIn($this, 'owner')->assertOk();
    $this->assertAuthenticatedAs($owner, toolbarGuard());
    toolbarSignIn($this, 'user')->assertOk();
    $this->assertAuthenticatedAs($user, toolbarGuard());

    $this->getJson('/user/confirmed-password-status')->assertOk();
    $this->assertAuthenticatedAs($user, toolbarGuard());
});

it('leaves a suspended user to Identity, which refuses the next request and signs the user out', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::suspended('suspended@identity-dev.test');

    toolbarSignIn($this, 'suspended')->assertOk();

    $this->getJson('/user/confirmed-password-status')->assertForbidden()->assertJson(['message' => 'Your account is suspended.']);
    $this->assertGuest(toolbarGuard());
});

it('refuses a request without the token of the framework', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('owner@identity-dev.test');

    $this->postJson('/identity-dev/login', ['who' => 'owner'])->assertStatus(419);
    $this->postJson('/identity-dev/logout')->assertStatus(419);

    $this->assertGuest(toolbarGuard());
});

it('accepts the token in the header that the cookie of the framework feeds', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('owner@identity-dev.test');

    $this->postJson('/identity-dev/login', ['who' => 'owner'], ['X-XSRF-TOKEN' => encrypt(CookieValuePrefix::create('XSRF-TOKEN', app('encrypter')->getKey()).csrf_token(), false)])->assertOk();
});

it('answers 404 for a local part that no user under the domain has', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('owner@identity-dev.test');

    toolbarSignIn($this, 'nobody')->assertNotFound();

    $this->assertGuest(toolbarGuard());
});

it('can never name a user outside the reserved domain', function (string $who) {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('real@example.com');
    ToolbarProbe::user('real@identity-dev.test.example.org');
    ToolbarProbe::user('1@identity-dev.test');

    toolbarSignIn($this, $who)->assertStatus(422);

    $this->assertGuest(toolbarGuard());
})->with([
    'a whole address' => ['real@example.com'],
    'an address under the domain' => ['1@identity-dev.test'],
    'a domain after the local part' => ['real@identity-dev.test.example.org'],
    'a key of nothing' => [''],
    'capitals' => ['Owner'],
    'a space' => ['own er'],
    'a slash' => ['../owner'],
    'a percent sign' => ['%'],
    'a longer local part than any address has' => [str_repeat('a', 65)],
    'a leading dot' => ['.owner'],
]);

it('refuses a local part that is not text', function () {
    /** @var DatabaseTestCase $this */
    $this->postJson('/identity-dev/login', ['who' => ['owner']], ['X-CSRF-TOKEN' => csrf_token()])->assertStatus(422);
    $this->postJson('/identity-dev/login', [], ['X-CSRF-TOKEN' => csrf_token()])->assertStatus(422);

    $this->assertGuest(toolbarGuard());
});

it('ignores any other field of the request: no key, address or role', function () {
    /** @var DatabaseTestCase $this */
    $real = ToolbarProbe::user('real@example.com');
    $owner = ToolbarProbe::user('owner@identity-dev.test');

    $this->postJson('/identity-dev/login', ['who' => 'owner', 'id' => $real->getKey(), 'email' => 'real@example.com', 'role' => 'owner', 'user_id' => $real->getKey()], ['X-CSRF-TOKEN' => csrf_token()])->assertOk();

    $this->assertAuthenticatedAs($owner, toolbarGuard());
});

it('refuses with a message that names the fix when the guard of Fortify cannot sign anyone in', function () {
    /** @var DatabaseTestCase $this */
    config(['auth.guards.tokens' => ['driver' => 'token', 'provider' => 'users'], 'fortify.guard' => 'tokens']);
    ToolbarProbe::user('owner@identity-dev.test');

    $response = toolbarSignIn($this, 'owner');

    expect($response->getStatusCode())->toBe(500)->and($response->json('message'))->toContain('"tokens"')->toContain('session guard');
});

it('signs out, ends the session and gives a new token', function () {
    /** @var DatabaseTestCase $this */
    $user = ToolbarProbe::user('owner@identity-dev.test');
    $this->actingAs($user, toolbarGuard());
    $token = csrf_token();
    $session = session()->getId();
    session()->put('left-behind', 'by the signed-in user');

    $this->postJson('/identity-dev/logout', [], ['X-CSRF-TOKEN' => $token])->assertOk();

    $this->assertGuest(toolbarGuard());
    expect(csrf_token())->not->toBe($token)->and(session()->getId())->not->toBe($session)->and(session()->has('left-behind'))->toBeFalse();
});

it('signs out a guest without a fuss', function () {
    /** @var DatabaseTestCase $this */
    $this->postJson('/identity-dev/logout', [], ['X-CSRF-TOKEN' => csrf_token()])->assertOk();
});

it('finds no user for a local part that ends in a line break or is longer than any address has', function () {
    /** @var DatabaseTestCase $this */
    ToolbarProbe::user('owner@identity-dev.test');

    expect(app(ReservedUsers::class)->find("owner\n"))->toBeNull()
        ->and(app(ReservedUsers::class)->find(str_repeat('a', 65)))->toBeNull()
        ->and(app(ReservedUsers::class)->find('owner'))->not->toBeNull();
});
