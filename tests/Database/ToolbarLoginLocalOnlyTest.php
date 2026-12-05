<?php

declare(strict_types=1);

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Studeo\IdentityDev\Tests\DatabaseTestCase;
use Studeo\IdentityDev\Tests\Support\RestrictionProbe;
use Studeo\IdentityDev\Tests\Support\ToolbarProbe;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function () {
    /** @var DatabaseTestCase $this */
    config(['identity.require_second_factor' => false]);
    RestrictionProbe::registerInLocal();
    $this->withSession([]);
    ToolbarProbe::user('owner@identity-dev.test');
});

/**
 * The three routes, each asked the way the toolbar asks, from a peer and to a host.
 *
 * @return array<string, Closure(DatabaseTestCase, string, array<string, string>): TestResponse<Response>>
 */
function toolbarAsks(): array
{
    return [
        'the list' => fn (DatabaseTestCase $test, string $url, array $server) => $test->withServerVariables($server)->getJson($url.'/identity-dev/users'),
        'the sign-in' => fn (DatabaseTestCase $test, string $url, array $server) => $test->withServerVariables($server)->postJson($url.'/identity-dev/login', ['who' => 'owner'], ['X-CSRF-TOKEN' => csrf_token()]),
        'the sign-out' => fn (DatabaseTestCase $test, string $url, array $server) => $test->withServerVariables($server)->postJson($url.'/identity-dev/logout', [], ['X-CSRF-TOKEN' => csrf_token()]),
    ];
}

it('answers a request from this machine to a local name', function (string $url, string $peer, Closure $ask) {
    /** @var DatabaseTestCase $this */
    expect($ask($this, $url, ['REMOTE_ADDR' => $peer])->getStatusCode())->toBe(200);
})->with([
    'localhost' => ['http://localhost', '127.0.0.1'],
    'the loopback address' => ['http://127.0.0.1:8000', '127.0.0.1'],
    'a name of Herd' => ['http://myapp.test', '127.0.0.1'],
    'a name under localhost' => ['http://app.localhost:8080', '127.0.0.1'],
    'the IPv6 loopback' => ['http://[::1]:8000', '::1'],
    'a mapped peer' => ['http://localhost', '::ffff:127.0.0.1'],
])->with(fn () => toolbarAsks());

it('refuses a request that arrives from another machine, with a message that names the fix', function (string $peer, Closure $ask) {
    /** @var DatabaseTestCase $this */
    $response = $ask($this, 'http://localhost', ['REMOTE_ADDR' => $peer]);

    expect($response->getStatusCode())->toBe(403)
        ->and($response->json('message'))->toContain('this machine')->toContain('localhost')->toContain('remove the registration');
    $this->assertGuest((string) config('fortify.guard'));
})->with([
    'a container bridge' => ['172.18.0.1'],
    'a private address' => ['10.0.0.5'],
    'a public address' => ['203.0.113.5'],
])->with(fn () => toolbarAsks());

it('refuses a request that was made to a name that a stranger could point at this machine', function (string $url, Closure $ask) {
    /** @var DatabaseTestCase $this */
    expect($ask($this, $url, ['REMOTE_ADDR' => '127.0.0.1'])->getStatusCode())->toBe(403);
    $this->assertGuest((string) config('fortify.guard'));
})->with([
    'a public name' => ['http://evil.example'],
    'localhost inside a public name' => ['http://localhost.evil.com'],
    'an address inside a public name' => ['http://127.0.0.1.evil.com'],
    'a private address' => ['http://10.0.0.5'],
])->with(fn () => toolbarAsks());

it('judges by the Host header and the connection, never by a header that a page or a proxy could set', function (array $headers) {
    /** @var DatabaseTestCase $this */
    $response = $this->withHeaders($headers)->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->getJson('http://evil.example/identity-dev/users');

    expect($response->getStatusCode())->toBe(403);
})->with([
    'a forwarded host' => [['X-Forwarded-Host' => 'localhost']],
    'a forwarded address' => [['X-Forwarded-For' => '127.0.0.1']],
    'both, and a forwarded protocol' => [['X-Forwarded-Host' => 'localhost', 'X-Forwarded-For' => '127.0.0.1', 'X-Forwarded-Proto' => 'http']],
    'a real-ip header' => [['X-Real-IP' => '127.0.0.1']],
]);

it('judges by the Host header also when the host trusts every proxy, which would let a forwarded host replace it', function () {
    /** @var DatabaseTestCase $this */
    TrustProxies::at('*');
    TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

    try {
        $response = $this->withHeaders(['X-Forwarded-Host' => 'localhost'])
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('http://evil.example/identity-dev/users');
    } finally {
        TrustProxies::flushState();
        Request::setTrustedProxies([], 0);
    }

    expect($response->getStatusCode())->toBe(403);
});

it('judges by the connection also when the host trusts every proxy', function () {
    /** @var DatabaseTestCase $this */
    TrustProxies::at('*');
    TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);

    try {
        $response = $this->withHeaders(['X-Forwarded-For' => '127.0.0.1', 'X-Forwarded-Host' => 'localhost'])
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])
            ->getJson('http://localhost/identity-dev/users');
    } finally {
        TrustProxies::flushState();
        Request::setTrustedProxies([], 0);
    }

    expect($response->getStatusCode())->toBe(403);
});

it('refuses before it reads the request: a stranger does not even get a list or a 404', function () {
    /** @var DatabaseTestCase $this */
    $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5'])->postJson('http://localhost/identity-dev/login', ['who' => 'nobody']);

    expect($response->getStatusCode())->toBe(403);
});

it('has the three routes of the toolbar, and no others of this package, in local with debug on', function () {
    /** @var DatabaseTestCase $this */
    $names = array_filter(array_map(fn ($route) => $route->getName(), app('router')->getRoutes()->getRoutes()), fn (?string $name) => str_starts_with((string) $name, 'identity-dev.'));

    expect($names)->toHaveCount(3);
});
