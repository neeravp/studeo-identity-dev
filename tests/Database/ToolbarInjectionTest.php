<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Studeo\IdentityDev\Http\InjectToolbar;
use Studeo\IdentityDev\IdentityDevServiceProvider;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

const TOOLBAR_PAGE = '<!doctype html><html><head><title>t</title></head><body><h1>Page</h1></body></html>';

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    RestrictionProbe::registerInLocal();
    Route::middleware('web')->group(function () {
        Route::get('/t/page', fn () => TOOLBAR_PAGE);
        Route::get('/t/view', fn () => response(TOOLBAR_PAGE)->header('Content-Type', 'text/html; charset=UTF-8'));
        Route::get('/t/error', fn () => abort(403, 'Not for you'));
        Route::get('/t/boom', fn () => throw new RuntimeException('boom'));
        Route::get('/t/redirect', fn () => redirect('/t/page'));
        Route::get('/t/json', fn () => response()->json(['a' => 1]));
        Route::get('/t/json-with-html', fn () => response(TOOLBAR_PAGE, 200, ['Content-Type' => 'application/json']));
        Route::get('/t/xml', fn () => response(TOOLBAR_PAGE, 200, ['Content-Type' => 'application/xhtml+xml']));
        Route::get('/t/download', fn () => response(TOOLBAR_PAGE, 200, ['Content-Type' => 'text/html', 'Content-Disposition' => 'attachment; filename=a.html']));
        Route::get('/t/stream', fn () => response()->stream(function () {
            echo TOOLBAR_PAGE;
        }, 200, ['Content-Type' => 'text/html']));
        Route::get('/t/file', fn () => response()->file(__FILE__, ['Content-Type' => 'text/html']));
        Route::get('/t/empty', fn () => response('', 204));
        Route::get('/t/not-modified', fn () => response(TOOLBAR_PAGE, 304));
        Route::get('/t/fragment', fn () => '<h1>A fragment</h1>');
        Route::get('/t/twice', fn () => '<html><body><identity-dev-toolbar data-users="/u"></identity-dev-toolbar></body></html>');
        Route::get('/t/length', fn () => response(TOOLBAR_PAGE, 200, ['Content-Length' => (string) strlen(TOOLBAR_PAGE), 'Content-Type' => 'text/html']));
        Route::post('/t/posted', fn () => TOOLBAR_PAGE);
        Route::get('/t/csp', fn () => response(TOOLBAR_PAGE, 200, ['Content-Security-Policy' => "default-src 'self'; script-src 'nonce-fromheader'"]));
    });
});

/**
 * @return TestResponse<SymfonyResponse>
 */
function toolbarPage(DatabaseTestCase $test, string $path = '/t/page'): TestResponse
{
    return $test->get($path);
}

it('puts the toolbar once before the closing body tag of a full page', function (string $path) {
    /** @var DatabaseTestCase $this */
    $content = (string) toolbarPage($this, $path)->getContent();

    expect(substr_count($content, '<identity-dev-toolbar'))->toBe(1)
        ->and(substr_count($content, '<script data-navigate-once'))->toBe(1)
        ->and($content)->toStartWith('<!doctype html><html><head><title>t</title></head><body><h1>Page</h1><identity-dev-toolbar')
        ->and($content)->toEndWith('</script></body></html>');
})->with(['a string' => ['/t/page'], 'a response with its own type' => ['/t/view']]);

it('puts the toolbar on the page of an error, which has no content type yet, so that a developer can change user from it', function (string $path, int $status) {
    /** @var DatabaseTestCase $this */
    $response = toolbarPage($this, $path);

    expect($response->getStatusCode())->toBe($status)->and((string) $response->getContent())->toContain('<identity-dev-toolbar');
})->with(['a refusal' => ['/t/error', 403], 'an exception' => ['/t/boom', 500]]);

it('puts the toolbar on a page whose response has no content type yet, as the framework hands it to the middleware', function () {
    /** @var DatabaseTestCase $this */
    $response = app(InjectToolbar::class)->handle(Request::create('/t/untyped'), fn () => new Response(TOOLBAR_PAGE));

    expect($response->headers->has('Content-Type'))->toBeFalse()->and((string) $response->getContent())->toContain('<identity-dev-toolbar');
});

it('gives the element the paths of its routes and no prefix of its own', function () {
    /** @var DatabaseTestCase $this */
    toolbarPage($this)->assertSee('data-users="/identity-dev/users" data-login="/identity-dev/login" data-logout="/identity-dev/logout"', false);
});

it('gives the element the address of the signed-in user, escaped, and an empty one for a guest', function () {
    /** @var DatabaseTestCase $this */
    toolbarPage($this)->assertSee('data-user=""', false);

    $user = ToolbarProbe::user('owner@identity-dev.test');
    $this->actingAs($user, (string) config('fortify.guard'));

    toolbarPage($this)->assertSee('data-user="owner@identity-dev.test"', false);
});

it('reads the signed-in user from the guard that fortify names', function () {
    /** @var DatabaseTestCase $this */
    config(['auth.guards.other' => ['driver' => 'session', 'provider' => 'users'], 'fortify.guard' => 'other']);
    Auth::guard('other')->setUser(ToolbarProbe::user('owner@identity-dev.test'));

    toolbarPage($this)->assertSee('data-user="owner@identity-dev.test"', false);
});

it('sends the script that is in the file of the package', function () {
    /** @var DatabaseTestCase $this */
    toolbarPage($this)->assertSee(trim((string) file_get_contents(dirname(__DIR__, 2).'/resources/toolbar.js')), false);
});

it('touches nothing that is not a page of the browser', function (string $path) {
    /** @var DatabaseTestCase $this */
    expect((string) toolbarPage($this, $path)->baseResponse->getContent())->not->toContain('<identity-dev-toolbar', '<script data-navigate-once');
})->with([
    'a redirect' => ['/t/redirect'],
    'JSON' => ['/t/json'],
    'JSON that holds a page' => ['/t/json-with-html'],
    'another type that holds a page' => ['/t/xml'],
    'a download' => ['/t/download'],
    'a file' => ['/t/file'],
    'no content' => ['/t/empty'],
    'not modified' => ['/t/not-modified'],
    'a fragment with no closing body tag' => ['/t/fragment'],
]);

it('adds nothing to a page that already has the toolbar', function () {
    /** @var DatabaseTestCase $this */
    $content = (string) toolbarPage($this, '/t/twice')->getContent();

    expect(substr_count($content, '<identity-dev-toolbar'))->toBe(1)->and($content)->not->toContain('<script');
});

it('does not touch a streamed response, which has no content to change', function () {
    /** @var DatabaseTestCase $this */
    $response = toolbarPage($this, '/t/stream');

    expect($response->streamedContent())->toBe(TOOLBAR_PAGE);
});

it('touches no request that asks for something other than a page', function (array $headers) {
    /** @var DatabaseTestCase $this */
    expect((string) $this->withHeaders($headers)->get('/t/page')->getContent())->toBe(TOOLBAR_PAGE);
})->with([
    'JSON' => [['Accept' => 'application/json']],
    'an Inertia visit' => [['X-Inertia' => 'true']],
    'a Livewire request' => [['X-Livewire' => 'true']],
]);

it('touches no request that is not a GET', function () {
    /** @var DatabaseTestCase $this */
    $this->withoutMiddleware(PreventRequestForgery::class);

    expect((string) $this->post('/t/posted')->getContent())->toBe(TOOLBAR_PAGE);
});

it('touches no HEAD request', function () {
    /** @var DatabaseTestCase $this */
    expect((string) $this->call('HEAD', '/t/page')->getContent())->toBe('');
});

it('drops the length of the body, which has grown', function () {
    /** @var DatabaseTestCase $this */
    $response = toolbarPage($this, '/t/length');

    expect($response->headers->has('Content-Length'))->toBeFalse()->and((string) $response->getContent())->toContain('<identity-dev-toolbar');
});

it('adds the toolbar once however many times the provider is registered', function () {
    /** @var DatabaseTestCase $this */
    app()->register(IdentityDevServiceProvider::class, true);
    app(Kernel::class)->appendMiddlewareToGroup('web', InjectToolbar::class);

    expect(substr_count((string) toolbarPage($this)->getContent(), '<identity-dev-toolbar'))->toBe(1);
});

it('gives the script no nonce when the host sets none', function () {
    /** @var DatabaseTestCase $this */
    toolbarPage($this)->assertSee('<script data-navigate-once>', false);
});

it('gives the script the nonce that Vite holds, the one that the frontends of Studeo read', function () {
    /** @var DatabaseTestCase $this */
    Vite::useCspNonce('fromvite');

    toolbarPage($this)->assertSee('<script data-navigate-once nonce="fromvite">', false);
});

it('gives the script the nonce of the policy in the header when Vite holds none', function () {
    /** @var DatabaseTestCase $this */
    toolbarPage($this, '/t/csp')->assertSee('<script data-navigate-once nonce="fromheader">', false);
});

it('prefers the nonce of Vite to the one in the header', function () {
    /** @var DatabaseTestCase $this */
    Vite::useCspNonce('fromvite');

    toolbarPage($this, '/t/csp')->assertSee('nonce="fromvite"', false)->assertDontSee('nonce="fromheader"', false);
});
