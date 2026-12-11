<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Studeo\IdentityDev\IdentityPreviewServiceProvider;
use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Fixtures\Middleware\RefuseEveryRequest;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;

const PREVIEW_HTML = '<!doctype html><html><head><title>Preview</title></head><body><h1>Preview</h1></body></html>';

function previewToolbarSetup(string $host = 'pmctquest.playstudeo.in', ?string $secret = null): PreviewGate
{
    app()->instance('env', 'preview');
    config([
        'app.debug' => false,
        'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
        'identity-dev.preview.secret' => $secret ?? str_repeat('p', 40),
        'identity-dev.preview.host' => $host,
    ]);

    app()->register(IdentityPreviewServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    Route::middleware('web')->group(function (): void {
        Route::get('/p/page', fn () => PREVIEW_HTML);
        Route::get('/p/csp', fn () => response(PREVIEW_HTML, 200, ['Content-Security-Policy' => "default-src 'self'; script-src 'nonce-hdrnonce'"]));
        Route::get('/p/redirect', fn () => redirect('/p/page'));
        Route::get('/p/json', fn () => response()->json(['ok' => true]));
        Route::post('/p/posted', fn () => PREVIEW_HTML);
    });

    return app(PreviewGate::class);
}

it('emits zero toolbar bytes to an unauthorized visitor without a preview cookie', function () {
    /** @var DatabaseTestCase $this */
    previewToolbarSetup();

    $response = $this->get('https://pmctquest.playstudeo.in/p/page');

    $response->assertOk();
    expect((string) $response->getContent())->toBe(PREVIEW_HTML);
});

it('emits zero toolbar bytes when the preview cookie is malformed, link-scoped, wrong-secret, wrong-scheme, or expired', function (Closure $buildCookies) {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $cookies = $buildCookies($gate, $now);

        $request = $this;
        foreach ($cookies as $name => $value) {
            $request = $request->withUnencryptedCookie($name, $value);
        }

        $response = $request->get('https://pmctquest.playstudeo.in/p/page');

        $response->assertOk();
        expect((string) $response->getContent())->toBe(PREVIEW_HTML);
    } finally {
        Date::setTestNow();
    }
})->with([
    'malformed' => [fn (): array => [PreviewGate::HTTPS_COOKIE_NAME => 'bad.cookie']],
    'link-scoped grant' => [fn (PreviewGate $gate, int $now): array => [PreviewGate::HTTPS_COOKIE_NAME => $gate->mintLinkGrant(1, $now)]],
    'wrong secret' => [function (PreviewGate $gate, int $now): array {
        $other = PreviewConfig::fromValues(str_repeat('o', 40), 'pmctquest.playstudeo.in');
        assert($other instanceof PreviewConfig);

        return [PreviewGate::HTTPS_COOKIE_NAME => (new PreviewGate($other, 'base64:'.base64_encode(str_repeat('t', 32))))->mintCookieGrant($now + 86400)];
    }],
    'http cookie sent over https' => [fn (PreviewGate $gate, int $now): array => [PreviewGate::HTTP_COOKIE_NAME => $gate->mintCookieGrant($now + 86400)]],
    'expired at exact boundary' => [fn (PreviewGate $gate, int $now): array => [PreviewGate::HTTPS_COOKIE_NAME => $gate->mintCookieGrant($now)]],
]);

it('emits zero toolbar bytes when raw HTTP_HOST does not match the configured preview host, even with X-Forwarded-Host', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $cookie = $gate->mintCookieGrant($now + 86400);

        TrustProxies::at('*');
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

        try {
            $response = $this->withHeaders(['X-Forwarded-Host' => 'pmctquest.playstudeo.in'])
                ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
                ->get('https://other.playstudeo.in/p/page');
        } finally {
            TrustProxies::flushState();
            Request::setTrustedProxies([], 0);
        }

        $response->assertOk();
        expect((string) $response->getContent())->toBe(PREVIEW_HTML);
    } finally {
        Date::setTestNow();
    }
});

it('injects the preview toolbar with Preview label, Lock path, and CSP nonce when a valid preview cookie is present', function (string $scheme, string $cookieName) {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $cookie = $gate->mintCookieGrant($now + 86400);
        Vite::useCspNonce('vite-preview-nonce');

        try {
            $response = $this->withUnencryptedCookie($cookieName, $cookie)
                ->get("{$scheme}://pmctquest.playstudeo.in/p/page");
        } finally {
            Vite::useCspNonce(null);
        }

        $content = (string) $response->getContent();
        $response->assertOk();
        expect(substr_count($content, '<identity-dev-toolbar'))->toBe(1)
            ->and($content)->toContain('data-label="Preview"')
            ->and($content)->toContain('data-lock="/identity-dev/lock"')
            ->and($content)->toContain('data-users="/identity-dev/users"')
            ->and($content)->toContain('<script data-navigate-once nonce="vite-preview-nonce">');
    } finally {
        Date::setTestNow();
    }
})->with([
    'https' => ['https', PreviewGate::HTTPS_COOKIE_NAME],
    'http' => ['http', PreviewGate::HTTP_COOKIE_NAME],
]);

it('does not inject the toolbar onto the unlock page even when a valid preview cookie is held', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $cookie = $gate->mintCookieGrant($now + 86400);

        $response = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/identity-dev/unlock');

        $response->assertOk();
        expect((string) $response->getContent())->not->toContain('<identity-dev-toolbar');
    } finally {
        Date::setTestNow();
    }
});

it('injects the preview toolbar on a 403 refusal response and skips non-page requests', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        app(Kernel::class)->appendMiddlewareToGroup('web', RefuseEveryRequest::class);
        $gate = previewToolbarSetup();
        Route::middleware('web')->get('/p/refused', fn () => PREVIEW_HTML);
        $cookie = $gate->mintCookieGrant($now + 86400);

        $refused = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/p/refused');
        expect($refused->getStatusCode())->toBe(403)
            ->and((string) $refused->getContent())->toContain('<identity-dev-toolbar');
    } finally {
        Date::setTestNow();
    }
});

it('skips toolbar injection on redirects, JSON, Livewire, Inertia, and POST even with a valid preview cookie', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $this->withoutMiddleware(PreventRequestForgery::class);
        $cookie = $gate->mintCookieGrant($now + 86400);

        $redirect = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)->get('https://pmctquest.playstudeo.in/p/redirect');
        $json = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)->get('https://pmctquest.playstudeo.in/p/json');
        $livewire = $this->withHeaders(['X-Livewire' => 'true'])->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)->get('https://pmctquest.playstudeo.in/p/page');
        $inertia = $this->withHeaders(['X-Inertia' => 'true'])->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)->get('https://pmctquest.playstudeo.in/p/page');
        $post = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)->post('https://pmctquest.playstudeo.in/p/posted');

        expect((string) $redirect->baseResponse->getContent())->not->toContain('<identity-dev-toolbar')
            ->and((string) $json->getContent())->not->toContain('<identity-dev-toolbar')
            ->and((string) $livewire->getContent())->toBe(PREVIEW_HTML)
            ->and((string) $inertia->getContent())->toBe(PREVIEW_HTML)
            ->and((string) $post->getContent())->toBe(PREVIEW_HTML);
    } finally {
        Date::setTestNow();
    }
});

it('stops injecting the toolbar at the exact expiry boundary and keeps injecting after toolbar logout', function () {
    /** @var DatabaseTestCase $this */
    $now = 1_700_000_000;
    Date::setTestNow(Date::createFromTimestampUTC($now));

    try {
        $gate = previewToolbarSetup();
        $this->withSession([]);
        ToolbarProbe::user('owner@identity-dev.test');
        $expiresAt = $now + 86400;
        $cookie = $gate->mintCookieGrant($expiresAt);

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/login', ['who' => 'owner'], ['X-CSRF-TOKEN' => csrf_token()])
            ->assertOk();

        $this->withCredentials()
            ->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->postJson('https://pmctquest.playstudeo.in/identity-dev/logout', [], ['X-CSRF-TOKEN' => csrf_token()])
            ->assertOk();

        Date::setTestNow(Date::createFromTimestampUTC($expiresAt - 1));
        $beforeExpiry = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/p/page');
        expect((string) $beforeExpiry->getContent())->toContain('<identity-dev-toolbar')->toContain('data-user=""');

        Date::setTestNow(Date::createFromTimestampUTC($expiresAt));
        $atExpiry = $this->withUnencryptedCookie(PreviewGate::HTTPS_COOKIE_NAME, $cookie)
            ->get('https://pmctquest.playstudeo.in/p/page');
        expect((string) $atExpiry->getContent())->toBe(PREVIEW_HTML);
    } finally {
        Date::setTestNow();
    }
});
