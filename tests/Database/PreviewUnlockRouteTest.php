<?php

declare(strict_types=1);

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Vite;
use Studeo\IdentityDev\Http\PreviewRequest;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;
use Symfony\Component\HttpFoundation\Cookie;

function previewUnlockSetup(
    string $host = 'pmctquest.playstudeo.in',
    ?string $secret = null,
    ?string $appKey = null,
): PreviewGate {
    $appKey ??= 'base64:'.base64_encode(str_repeat('k', 32));
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => $appKey,
        'identity-dev.preview.secret' => $secret ?? str_repeat('s', 40),
        'identity-dev.preview.host' => $host,
    ]);

    app()->register(IdentityPreviewServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    return app(PreviewGate::class);
}

function previewUnlockCookie(PreviewGate $gate, int $days = 1, bool $secure = true): string
{
    $expiresAt = Date::now()->unix() + ($days * 86400);

    return $gate->mintCookieGrant($expiresAt);
}

it('renders the standalone preview unlock page with CSP nonces, noindex, no-store, and fragment auto-submit', function () {
    /** @var DatabaseTestCase $this */
    previewUnlockSetup();
    Vite::useCspNonce('vite-unlock-nonce');

    try {
        $response = $this->get('https://pmctquest.playstudeo.in/identity-dev/unlock');
    } finally {
        Vite::useCspNonce(null);
    }

    $response->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertSee('<form id="preview-unlock-form" method="post" action="/identity-dev/unlock">', false)
        ->assertSee('name="_token"', false)
        ->assertSee('name="grant"', false)
        ->assertSee('history.replaceState', false)
        ->assertSee('nonce="vite-unlock-nonce"', false);

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $response->headers->get('Content-Security-Policy'))
        ->toContain("script-src 'nonce-vite-unlock-nonce'")
        ->toContain("style-src 'nonce-vite-unlock-nonce'");
});

it('generates a random CSP nonce matching the response header when Vite sets none', function () {
    /** @var DatabaseTestCase $this */
    previewUnlockSetup();
    Vite::useCspNonce(null);

    $response = $this->get('https://pmctquest.playstudeo.in/identity-dev/unlock');
    $csp = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/script-src 'nonce-([^']+)'/", $csp, $match);
    $nonce = $match[1] ?? '';

    $response->assertOk();
    expect($nonce)->not->toBe('')
        ->and((string) $response->getContent())->toContain('nonce="'.$nonce.'"');
});

it('returns 404 on unlock routes when raw HTTP_HOST does not match the configured preview host, even with X-Forwarded-Host', function () {
    /** @var DatabaseTestCase $this */
    $gate = previewUnlockSetup();
    $this->withSession([]);
    $grant = $gate->mintLinkGrant(1);

    TrustProxies::at('*');
    TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

    try {
        $get = $this->withHeaders(['X-Forwarded-Host' => 'pmctquest.playstudeo.in'])
            ->get('https://other.playstudeo.in/identity-dev/unlock');
        $post = $this->withHeaders(['X-Forwarded-Host' => 'pmctquest.playstudeo.in'])
            ->post('https://other.playstudeo.in/identity-dev/unlock', [
                '_token' => csrf_token(),
                'grant' => $grant,
            ]);
    } finally {
        TrustProxies::flushState();
        Request::setTrustedProxies([], 0);
    }

    $get->assertNotFound();
    $post->assertNotFound();
    expect($post->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false))->toBeNull();
});

it('requires a valid CSRF token on POST unlock and sets no cookie without one', function () {
    /** @var DatabaseTestCase $this */
    $gate = previewUnlockSetup();
    $grant = $gate->mintLinkGrant(1);

    $response = $this->postJson('https://pmctquest.playstudeo.in/identity-dev/unlock', [
        'grant' => $grant,
    ]);

    $response->assertStatus(419);
    expect($response->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false))->toBeNull();
});

it('unlocks with a valid 1d to 3d link grant, sets an unencrypted HttpOnly Lax cookie aligned to exact expiry, and supports HTML and JSON', function (int $days, bool $secure) {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        $grant = $gate->mintLinkGrant($days, $now);
        $expectedExpiresAt = $now + ($days * 86400);
        $scheme = $secure ? 'https' : 'http';
        $cookieName = $gate->cookieName($secure);

        $htmlResponse = $this->post("{$scheme}://pmctquest.playstudeo.in/identity-dev/unlock", [
            '_token' => csrf_token(),
            'grant' => $grant,
        ]);

        $htmlResponse->assertRedirect('/')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        expect((string) $htmlResponse->headers->get('Cache-Control'))->toContain('no-store');

        $cookie = $htmlResponse->getCookie($cookieName, false);
        expect($cookie)->toBeInstanceOf(Cookie::class);
        /** @var Cookie $cookie */
        expect($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->isSecure())->toBe($secure)
            ->and($cookie->getSameSite())->toBe(Cookie::SAMESITE_LAX)
            ->and($cookie->getPath())->toBe('/')
            ->and($cookie->getExpiresTime())->toBe($expectedExpiresAt)
            ->and($gate->remainingSeconds($expectedExpiresAt, $now))->toBe($days * 86400)
            ->and($gate->verifyCookieGrant((string) $cookie->getValue(), $now))->toBe($expectedExpiresAt);

        $jsonResponse = $this->postJson("{$scheme}://pmctquest.playstudeo.in/identity-dev/unlock", [
            'grant' => $grant,
        ], ['X-CSRF-TOKEN' => csrf_token()]);

        $jsonResponse->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJson(['unlocked' => true, 'expires_at' => $expectedExpiresAt]);
        expect((string) $jsonResponse->headers->get('Cache-Control'))->toContain('no-store');
    } finally {
        Date::setTestNow();
    }
})->with([
    '1d over https' => [1, true],
    '2d over https' => [2, true],
    '3d over http' => [3, false],
]);

it('rejects missing, malformed, tampered, expired, wrong-secret, and cookie-scoped grants without setting a cookie', function (Closure $buildGrant) {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        $grant = $buildGrant($gate, $now);

        $json = $this->postJson('https://pmctquest.playstudeo.in/identity-dev/unlock', [
            'grant' => $grant,
        ], ['X-CSRF-TOKEN' => csrf_token()]);

        $json->assertStatus(422)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertJsonValidationErrors('grant');
        expect((string) $json->headers->get('Cache-Control'))->toContain('no-store')
            ->and($json->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false))->toBeNull();

        $html = $this->post('https://pmctquest.playstudeo.in/identity-dev/unlock', [
            '_token' => csrf_token(),
            'grant' => $grant,
        ]);

        $html->assertRedirect('/identity-dev/unlock')
            ->assertSessionHasErrors('grant');
        expect($html->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false))->toBeNull();

        $this->get('https://pmctquest.playstudeo.in/identity-dev/unlock')
            ->assertOk()
            ->assertSee('role="alert"', false);
    } finally {
        Date::setTestNow();
    }
})->with([
    'empty' => [fn (): string => ''],
    'malformed' => [fn (): string => 'not-a-grant'],
    'tampered signature' => [function (PreviewGate $gate, int $now): string {
        $grant = $gate->mintLinkGrant(1, $now);

        return substr($grant, 0, -1).($grant[-1] === 'a' ? 'b' : 'a');
    }],
    'expired at exact boundary' => [function (PreviewGate $gate, int $now): string {
        return $gate->mintLinkGrant(1, $now - 86400);
    }],
    'wrong secret' => [function (PreviewGate $gate, int $now): string {
        $other = PreviewConfig::fromValues(str_repeat('q', 40), 'pmctquest.playstudeo.in');
        assert($other instanceof PreviewConfig);

        return (new PreviewGate($other, 'base64:'.base64_encode(str_repeat('k', 32))))->mintLinkGrant(1, $now);
    }],
    'cookie scoped grant' => [function (PreviewGate $gate, int $now): string {
        return $gate->mintCookieGrant($now + 86400);
    }],
]);

it('throttles POST unlock after five attempts per ten minutes', function () {
    /** @var DatabaseTestCase $this */
    previewUnlockSetup();
    $this->withSession([]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson('https://pmctquest.playstudeo.in/identity-dev/unlock', [
            'grant' => 'bad',
        ], ['X-CSRF-TOKEN' => csrf_token()])->assertStatus(422);
    }

    $this->postJson('https://pmctquest.playstudeo.in/identity-dev/unlock', [
        'grant' => 'bad',
    ], ['X-CSRF-TOKEN' => csrf_token()])->assertStatus(429);
});

it('returns 404 on preview toolbar and lock routes when preview cookie is missing, invalid, wrong-host, or expired', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        ToolbarProbe::user('owner@identity-dev.test');

        $this->getJson('https://pmctquest.playstudeo.in/identity-dev/users')->assertNotFound();
        $this->postJson('https://pmctquest.playstudeo.in/identity-dev/login', ['who' => 'owner'], ['X-CSRF-TOKEN' => csrf_token()])->assertNotFound();
        $this->postJson('https://pmctquest.playstudeo.in/identity-dev/logout', [], ['X-CSRF-TOKEN' => csrf_token()])->assertNotFound();
        $this->postJson('https://pmctquest.playstudeo.in/identity-dev/lock', [], ['X-CSRF-TOKEN' => csrf_token()])->assertNotFound();

        $linkGrant = $gate->mintLinkGrant(1, $now);
        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $linkGrant)
            ->getJson('https://pmctquest.playstudeo.in/identity-dev/users')
            ->assertNotFound();

        $cookieGrant = $gate->mintCookieGrant($now + 86400);
        TrustProxies::at('*');
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

        try {
            $this->withCredentials()
                ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
                ->withHeaders(['X-Forwarded-Host' => 'pmctquest.playstudeo.in'])
                ->getJson('https://evil.playstudeo.in/identity-dev/users')
                ->assertNotFound();
        } finally {
            TrustProxies::flushState();
            Request::setTrustedProxies([], 0);
        }

        Date::setTestNow(Date::createFromTimestampUTC($now + 86400));

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->getJson('https://pmctquest.playstudeo.in/identity-dev/users')
            ->assertNotFound();
    } finally {
        Date::setTestNow();
    }
});

it('serves users, login, and logout with a valid preview cookie while keeping unlock active after logout', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        $owner = ToolbarProbe::user('owner@identity-dev.test');
        $cookieGrant = $gate->mintCookieGrant($now + 86400);

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->getJson('https://pmctquest.playstudeo.in/identity-dev/users')
            ->assertOk()
            ->assertJsonPath('seeded.0.email', 'owner@identity-dev.test');

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/login', ['who' => 'owner'], ['X-CSRF-TOKEN' => csrf_token()])
            ->assertOk()
            ->assertJson(['who' => 'owner']);

        $this->assertAuthenticatedAs($owner, (string) config('fortify.guard'));

        $logout = $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/logout', [], ['X-CSRF-TOKEN' => csrf_token()]);

        $logout->assertOk();
        $this->assertGuest((string) config('fortify.guard'));
        expect($logout->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false))->toBeNull();

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->getJson('https://pmctquest.playstudeo.in/identity-dev/users')
            ->assertOk();
    } finally {
        Date::setTestNow();
    }
});

it('locks preview access on POST lock by expiring the cookie, logging out, invalidating the session, and regenerating CSRF token', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        $owner = ToolbarProbe::user('owner@identity-dev.test');
        $this->actingAs($owner, (string) config('fortify.guard'));
        $cookieGrant = $gate->mintCookieGrant($now + 86400);
        $oldToken = csrf_token();
        $oldSession = session()->getId();

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/lock', [])
            ->assertStatus(419);

        $jsonLock = $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/lock', [], ['X-CSRF-TOKEN' => $oldToken]);

        $jsonLock->assertOk()->assertJson(['locked' => true]);
        $expired = $jsonLock->getCookie(PreviewGate::HTTPS_COOKIE_NAME, false);
        expect($expired)->toBeInstanceOf(Cookie::class);
        /** @var Cookie $expired */
        expect($expired->getValue())->toBe('')
            ->and($expired->getExpiresTime())->toBe(1)
            ->and(csrf_token())->not->toBe($oldToken)
            ->and(session()->getId())->not->toBe($oldSession);
        $this->assertGuest((string) config('fortify.guard'));

        $htmlLock = $this->withUnencryptedCookie(PreviewGate::HTTP_COOKIE_NAME, $cookieGrant)
            ->post('http://pmctquest.playstudeo.in/identity-dev/lock', ['_token' => csrf_token()]);

        $htmlLock->assertRedirect('/');
        $httpExpired = $htmlLock->getCookie(PreviewGate::HTTP_COOKIE_NAME, false);
        expect($httpExpired)->toBeInstanceOf(Cookie::class);
        /** @var Cookie $httpExpired */
        expect($httpExpired->getValue())->toBe('')
            ->and($httpExpired->getExpiresTime())->toBe(1);
    } finally {
        Date::setTestNow();
    }
});

it('revokes previously minted links and active cookies immediately when preview.secret is rotated', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewUnlockSetup();
        $this->withSession([]);
        $linkGrant = $gate->mintLinkGrant(1, $now);
        $cookieGrant = $gate->mintCookieGrant($now + 86400);

        $rotatedConfig = PreviewConfig::fromValues(str_repeat('r', 40), 'pmctquest.playstudeo.in');
        assert($rotatedConfig instanceof PreviewConfig);
        $rotatedGate = new PreviewGate($rotatedConfig, 'base64:'.base64_encode(str_repeat('k', 32)));
        app()->instance(PreviewConfig::class, $rotatedConfig);
        app()->instance(PreviewGate::class, $rotatedGate);
        app()->instance(PreviewRequest::class, new PreviewRequest($rotatedGate));

        $this->postJson('https://pmctquest.playstudeo.in/identity-dev/unlock', [
            'grant' => $linkGrant,
        ], ['X-CSRF-TOKEN' => csrf_token()])->assertStatus(422);

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->getJson('https://pmctquest.playstudeo.in/identity-dev/users')
            ->assertNotFound();

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookieGrant)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/lock', [], ['X-CSRF-TOKEN' => csrf_token()])
            ->assertNotFound();
    } finally {
        Date::setTestNow();
    }
});
