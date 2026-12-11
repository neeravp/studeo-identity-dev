<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Studeo\Identity\Http\Middleware\ConfirmPasswordInSession;
use Studeo\Identity\Http\Middleware\EnsureAccountIsNotRestricted;
use Studeo\Identity\Models\Role;
use Studeo\Identity\Support\Tier;
use Studeo\IdentityDev\Http\PreviewRequest;
use Studeo\IdentityDev\Http\RelaxIdentityForPreview;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Models\DevUser;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;

function previewRelaxSetup(string $host = 'pmctquest.playstudeo.in', ?string $secret = null): PreviewGate
{
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
        'identity-dev.preview.secret' => $secret ?? str_repeat('r', 40),
        'identity-dev.preview.host' => $host,
    ]);

    app()->register(IdentityPreviewServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    return app(PreviewGate::class);
}

function previewRelaxAdmin(string $email = 'global-admin@identity-dev.test'): DevUser
{
    $user = ToolbarProbe::user($email, 'Admin');
    Role::firstOrCreate(['slug' => 'global-admin'], ['name' => 'Global admin', 'tier' => Tier::GlobalAdmin])
        ->users()
        ->attach($user->getKey());

    return $user;
}

it('keeps second factor, email verification, and password confirmation enforced in preview without a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    previewRelaxSetup();
    $this->withoutMiddleware(PreventRequestForgery::class);

    $admin = previewRelaxAdmin();
    $ordinary = ToolbarProbe::user('user@identity-dev.test', 'Ordinary');
    $unverified = ToolbarProbe::user('unverified@identity-dev.test', 'Unverified', verified: false);
    $guard = (string) config('fortify.guard');

    $this->actingAs($admin, $guard)
        ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
        ->assertStatus(428)
        ->assertJson(['code' => 'two_factor_required']);

    $this->flushSession();
    Auth::forgetGuards();

    $this->actingAs($unverified, $guard)
        ->getJson('https://pmctquest.playstudeo.in/api/identity/passkeys')
        ->assertStatus(428)
        ->assertJson(['code' => 'email_verification_required']);

    $this->flushSession();
    Auth::forgetGuards();

    $this->actingAs($ordinary, $guard)
        ->putJson('https://pmctquest.playstudeo.in/user/password', [])
        ->assertStatus(423);

    $this->actingAs($ordinary, $guard)
        ->putJson('https://pmctquest.playstudeo.in/api/identity/username', [])
        ->assertStatus(423);
});

it('relaxes second factor and email verification for @identity-dev.test accounts across web, Livewire, and API when preview cookie is valid, and restores config', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        config([
            'identity.require_second_factor' => 'admins',
            'identity.require_verified_email' => true,
        ]);
        $gate = previewRelaxSetup();
        $this->withoutMiddleware(PreventRequestForgery::class);
        Route::middleware('web')->group(function (): void {
            Route::get('/p/web-ok', fn () => response('ok'));
            Route::post('/p/livewire-ok', fn () => response()->json(['ok' => true]));
        });

        $admin = previewRelaxAdmin();
        $unverified = ToolbarProbe::user('unverified@identity-dev.test', 'Unverified', verified: false);
        $guard = (string) config('fortify.guard');
        $cookie = $gate->mintCookieGrant($now + 86400);

        $this->actingAs($admin, $guard)
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/p/web-ok')
            ->assertOk();

        expect(config('identity.require_second_factor'))->toBe('admins')
            ->and(config('identity.require_verified_email'))->toBeTrue();

        $this->actingAs($admin, $guard)
            ->withHeaders(['X-Livewire' => 'true'])
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->post('https://pmctquest.playstudeo.in/p/livewire-ok')
            ->assertOk();

        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertOk();

        $this->flushSession();
        Auth::forgetGuards();

        $this->actingAs($unverified, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/passkeys')
            ->assertOk();

        expect(config('identity.require_second_factor'))->toBe('admins')
            ->and(config('identity.require_verified_email'))->toBeTrue();
    } finally {
        Date::setTestNow();
    }
});

it('relaxes password confirmation on web and stateful API for @identity-dev.test users while keeping stateless API at 423', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        RestrictionProbe::startApiSession();
        $gate = previewRelaxSetup();
        $this->withoutMiddleware(PreventRequestForgery::class);

        $admin = previewRelaxAdmin();
        $guard = (string) config('fortify.guard');
        $cookie = $gate->mintCookieGrant($now + 86400);

        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->putJson('https://pmctquest.playstudeo.in/user/password', [])
            ->assertStatus(422);

        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->putJson('https://pmctquest.playstudeo.in/api/identity/username', [])
            ->assertStatus(422);
    } finally {
        Date::setTestNow();
    }
});

it('leaves stateless API requests without a session at 423 even with a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewRelaxSetup();
        $admin = previewRelaxAdmin();
        $cookie = $gate->mintCookieGrant($now + 86400);

        $response = $this->actingAs($admin, (string) config('fortify.guard'))
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->putJson('https://pmctquest.playstudeo.in/api/identity/username', []);

        $response->assertStatus(423)
            ->assertJson(['message' => 'Password confirmation needs a session.']);
    } finally {
        Date::setTestNow();
    }
});

it('restores identity configuration in finally even when a relaxed request throws an exception', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        config([
            'identity.require_second_factor' => 'admins',
            'identity.require_verified_email' => true,
        ]);
        $gate = previewRelaxSetup();
        $admin = previewRelaxAdmin();
        $cookie = $gate->mintCookieGrant($now + 86400);

        $request = Request::create(
            'https://pmctquest.playstudeo.in/p/throws',
            'GET',
            [],
            [PreviewGate::HTTPS_COOKIE_NAME => $cookie],
            [],
            ['HTTP_HOST' => 'pmctquest.playstudeo.in', 'HTTPS' => 'on'],
        );
        $request->setUserResolver(fn (): DevUser => $admin);

        expect(fn () => app(RelaxIdentityForPreview::class)->handle($request, function (): never {
            expect(config('identity.require_second_factor'))->toBeFalse()
                ->and(config('identity.require_verified_email'))->toBeFalse();

            throw new RuntimeException('preview boom');
        }))->toThrow(RuntimeException::class, 'preview boom');

        expect(config('identity.require_second_factor'))->toBe('admins')
            ->and(config('identity.require_verified_email'))->toBeTrue();
    } finally {
        Date::setTestNow();
    }
});

it('never relaxes non-@identity-dev.test accounts even when the visitor holds a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        RestrictionProbe::startApiSession();
        $gate = previewRelaxSetup();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $cookie = $gate->mintCookieGrant($now + 86400);
        $guard = (string) config('fortify.guard');

        $realAdmin = previewRelaxAdmin('real-admin@example.com');
        $realOrdinary = ToolbarProbe::user('real-user@example.com', 'Real User');
        $realUnverified = ToolbarProbe::user('real-unverified@example.com', 'Real Unverified', verified: false);

        $this->actingAs($realAdmin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertStatus(428)
            ->assertJson(['code' => 'two_factor_required']);

        $this->flushSession();
        Auth::forgetGuards();

        $this->actingAs($realUnverified, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/passkeys')
            ->assertStatus(428)
            ->assertJson(['code' => 'email_verification_required']);

        $this->flushSession();
        Auth::forgetGuards();

        $this->actingAs($realOrdinary, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->putJson('https://pmctquest.playstudeo.in/user/password', [])
            ->assertStatus(423);

        $this->actingAs($realOrdinary, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->putJson('https://pmctquest.playstudeo.in/api/identity/username', [])
            ->assertStatus(423);
    } finally {
        Date::setTestNow();
    }
});

it('keeps a suspended @identity-dev.test user refused by Identity even with a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewRelaxSetup();
        $suspended = ToolbarProbe::suspended('suspended@identity-dev.test');
        $cookie = $gate->mintCookieGrant($now + 86400);

        $this->actingAs($suspended, (string) config('fortify.guard'))
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertForbidden()
            ->assertJson(['message' => 'Your account is suspended.']);
    } finally {
        Date::setTestNow();
    }
});

it('immediately re-enforces 2FA on an active seeded admin session at the exact expiry boundary and on secret rotation', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewRelaxSetup();
        $admin = previewRelaxAdmin();
        $guard = (string) config('fortify.guard');
        $expiresAt = $now + 86400;
        $cookie = $gate->mintCookieGrant($expiresAt);

        Date::setTestNow(Date::createFromTimestampUTC($expiresAt - 1));
        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertOk();

        Date::setTestNow(Date::createFromTimestampUTC($expiresAt));
        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertStatus(428)
            ->assertJson(['code' => 'two_factor_required']);

        Date::setTestNow(Date::createFromTimestampUTC($now));
        $rotatedConfig = PreviewConfig::fromValues(str_repeat('n', 40), 'pmctquest.playstudeo.in');
        assert($rotatedConfig instanceof PreviewConfig);
        $rotatedGate = new PreviewGate($rotatedConfig, 'base64:'.base64_encode(str_repeat('x', 32)));
        app()->instance(PreviewConfig::class, $rotatedConfig);
        app()->instance(PreviewGate::class, $rotatedGate);
        app()->instance(PreviewRequest::class, new PreviewRequest($rotatedGate));

        $this->actingAs($admin, $guard)
            ->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->getJson('https://pmctquest.playstudeo.in/api/identity/admin/roles')
            ->assertStatus(428)
            ->assertJson(['code' => 'two_factor_required']);
    } finally {
        Date::setTestNow();
    }
});

it('does not relax when raw HTTP_HOST does not match the configured preview host, even with X-Forwarded-Host', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewRelaxSetup();
        $admin = previewRelaxAdmin();
        $cookie = $gate->mintCookieGrant($now + 86400);

        TrustProxies::at('*');
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

        try {
            $response = $this->actingAs($admin, (string) config('fortify.guard'))
                ->withCredentials()
                ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
                ->withHeaders(['X-Forwarded-Host' => 'pmctquest.playstudeo.in'])
                ->getJson('https://other.playstudeo.in/api/identity/admin/roles');
        } finally {
            TrustProxies::flushState();
            Request::setTrustedProxies([], 0);
        }

        $response->assertStatus(428)
            ->assertJson(['code' => 'two_factor_required']);
    } finally {
        Date::setTestNow();
    }
});

it('orders RelaxIdentityForPreview after session start and authentication and before restrictions and confirmation', function (string $routeName) {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::startApiSession();
    previewRelaxSetup();
    $this->withoutMiddleware(PreventRequestForgery::class);
    $this->actingAs(previewRelaxAdmin(), (string) config('fortify.guard'))->putJson('https://pmctquest.playstudeo.in/user/password', []);

    $router = app(Router::class);
    $route = $router->getRoutes()->getByName($routeName) ?? throw new RuntimeException("No route named [{$routeName}].");
    $stack = array_flip(array_map(fn ($middleware) => is_string($middleware) ? explode(':', $middleware)[0] : '', $router->gatherRouteMiddleware($route)));

    $session = $stack[StartSession::class] ?? throw new RuntimeException('The route does not start a session.');
    $authSession = $stack[AuthenticateSession::class] ?? throw new RuntimeException('The route does not authenticate the session.');
    $relax = $stack[RelaxIdentityForPreview::class] ?? throw new RuntimeException('The route does not hold RelaxIdentityForPreview.');
    $restricted = $stack[EnsureAccountIsNotRestricted::class] ?? throw new RuntimeException('The route does not hold EnsureAccountIsNotRestricted.');
    $confirmation = $stack[RequirePassword::class] ?? $stack[ConfirmPasswordInSession::class] ?? throw new RuntimeException('The route does not ask for a confirmation.');

    expect($relax)->toBeGreaterThan($session)
        ->toBeGreaterThan($authSession)
        ->toBeLessThan($restricted)
        ->toBeLessThan($confirmation);
})->with(['user-password.update', 'identity.username.update']);

it('does not stamp auth.password_confirmed_at on a guest session even with a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewRelaxSetup();
        $cookie = $gate->mintCookieGrant($now + 86400);
        Route::middleware('web')->get('/p/guest', fn () => response('guest'));

        $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/p/guest')
            ->assertOk();

        expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
    } finally {
        Date::setTestNow();
    }
});
