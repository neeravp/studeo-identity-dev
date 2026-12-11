<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\PreviewConfig;
use Studeo\IdentityDev\Support\PreviewGate;
use Symfony\Component\HttpFoundation\Cookie;

function makeGate(string $host = 'pmctquest.playstudeo.in', ?string $secret = null, string $appKey = 'base64:app-key-one'): PreviewGate
{
    $config = PreviewConfig::fromValues($secret ?? str_repeat('x', 40), $host);
    expect($config)->not->toBeNull();
    /** @var PreviewConfig $config */

    return new PreviewGate($config, $appKey);
}

it('mints and verifies a link grant bound to the preview host and secret', function () {
    $now = 1_700_000_000;
    $gate = makeGate();
    $grant = $gate->mintLinkGrant(2, $now);

    expect($gate->verifyLinkGrant($grant, $now))->toBe($now + 2 * 86400)
        ->and($gate->mintLinkUrl(2, 'https', $now))->toBe('https://pmctquest.playstudeo.in/identity-dev/unlock#grant='.$grant);
});

it('separates link grants and cookie grants so neither is accepted as the other', function () {
    $now = 1_700_000_000;
    $gate = makeGate();
    $linkGrant = $gate->mintLinkGrant(1, $now);
    $expiresAt = $gate->verifyLinkGrant($linkGrant, $now);
    expect($expiresAt)->not->toBeNull();
    /** @var int $expiresAt */
    $cookieGrant = $gate->mintCookieGrant($expiresAt);

    expect($gate->verifyCookieGrant($linkGrant, $now))->toBeNull()
        ->and($gate->verifyLinkGrant($cookieGrant, $now))->toBeNull()
        ->and($gate->verifyCookieGrant($cookieGrant, $now))->toBe($expiresAt);
});

it('binds link and cookie grants to the single configured host, preview secret, and app key', function () {
    $now = 1_700_000_000;
    $gate = makeGate('kjkce.playstudeo.in', str_repeat('a', 40), 'key-one');
    $linkGrant = $gate->mintLinkGrant(1, $now);
    $cookieGrant = $gate->mintCookieGrant($now + 86400);

    $otherHost = makeGate('pmctquest.playstudeo.in', str_repeat('a', 40), 'key-one');
    $otherSecret = makeGate('kjkce.playstudeo.in', str_repeat('b', 40), 'key-one');
    $otherAppKey = makeGate('kjkce.playstudeo.in', str_repeat('a', 40), 'key-two');

    foreach ([$otherHost, $otherSecret, $otherAppKey] as $differentGate) {
        expect($differentGate->verifyLinkGrant($linkGrant, $now))->toBeNull()
            ->and($differentGate->verifyCookieGrant($cookieGrant, $now))->toBeNull();
    }
});

it('enforces exact expiry and the three-day ceiling on both link and cookie grants', function () {
    $now = 1_700_000_000;
    $gate = makeGate();
    $linkGrant = $gate->mintLinkGrant(3, $now);
    $expiresAt = $now + 3 * 86400;
    $cookieGrant = $gate->mintCookieGrant($expiresAt);

    expect($gate->verifyLinkGrant($linkGrant, $expiresAt - 1))->toBe($expiresAt)
        ->and($gate->verifyCookieGrant($cookieGrant, $expiresAt - 1))->toBe($expiresAt)
        ->and($gate->verifyLinkGrant($linkGrant, $expiresAt))->toBeNull()
        ->and($gate->verifyCookieGrant($cookieGrant, $expiresAt))->toBeNull()
        ->and($gate->verifyLinkGrant($linkGrant, $now - 1))->toBeNull()
        ->and($gate->verifyCookieGrant($cookieGrant, $now - 1))->toBeNull();
});

it('builds an HttpOnly Lax cookie aligned to the grant expiry with __Host- prefix on https', function () {
    $now = 1_700_000_000;
    $gate = makeGate();
    $expiresAt = $now + 2 * 86400;

    $httpsCookie = $gate->makeCookie($expiresAt, true, $now + 600);
    $httpCookie = $gate->makeCookie($expiresAt, false, $now + 600);

    expect($httpsCookie->getName())->toBe(PreviewGate::HTTPS_COOKIE_NAME)
        ->and($httpsCookie->isSecure())->toBeTrue()
        ->and($httpsCookie->isHttpOnly())->toBeTrue()
        ->and($httpsCookie->getSameSite())->toBe(Cookie::SAMESITE_LAX)
        ->and($httpsCookie->getPath())->toBe('/')
        ->and($httpsCookie->getDomain())->toBeNull()
        ->and($gate->verifyCookieGrant((string) $httpsCookie->getValue(), $now + 600))->toBe($expiresAt)
        ->and($gate->remainingSeconds($expiresAt, $now + 600))->toBe(2 * 86400 - 600)
        ->and($httpCookie->getName())->toBe(PreviewGate::HTTP_COOKIE_NAME)
        ->and($httpCookie->isSecure())->toBeFalse();
});

it('creates an expired clearing cookie and checks host headers cleanly', function () {
    $gate = makeGate('pmctquest.playstudeo.in');
    $expired = $gate->expireCookie(true);

    expect($expired->getName())->toBe(PreviewGate::HTTPS_COOKIE_NAME)
        ->and($expired->getValue())->toBe('')
        ->and($expired->getExpiresTime())->toBe(1)
        ->and($expired->isSecure())->toBeTrue()
        ->and($expired->isHttpOnly())->toBeTrue()
        ->and($gate->allowsHost('pmctquest.playstudeo.in:443'))->toBeTrue()
        ->and($gate->allowsHost('other.playstudeo.in'))->toBeFalse();
});

it('refuses to mint a link grant outside the allowed day bounds', function (int $days) {
    expect(fn () => makeGate()->mintLinkGrant($days, 1_700_000_000))->toThrow(InvalidArgumentException::class);
})->with([0, -1, 4]);
