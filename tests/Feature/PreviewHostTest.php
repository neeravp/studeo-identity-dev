<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\PreviewHost;

it('normalizes preview hostnames to lower case without surrounding whitespace or trailing dots', function (string $input, string $expected) {
    expect(PreviewHost::normalize($input))->toBe($expected);
})->with([
    'upper case and whitespace' => ['  Preview.Example.COM  ', 'preview.example.com'],
    'trailing dot' => ['kjkce.playstudeo.in.', 'kjkce.playstudeo.in'],
    'already normalized' => ['pmctquest.playstudeo.in', 'pmctquest.playstudeo.in'],
]);

it('accepts a single valid hostname for preview configuration', function (string $host) {
    expect(PreviewHost::isValid($host))->toBeTrue();
})->with([
    'subdomain' => ['kjkce.playstudeo.in'],
    'another subdomain' => ['pmctquest.playstudeo.in'],
    'mixed case with trailing dot' => ['Preview.Example.Com.'],
    'single label host' => ['preview'],
    'hyphenated label' => ['client-1.preview-site.example'],
]);

it('rejects empty, multi-host, wildcard, scheme, port, path, or whitespace preview host values', function (string $host) {
    expect(PreviewHost::isValid($host))->toBeFalse();
})->with([
    'empty' => [''],
    'spaces only' => ['   '],
    'leading space' => [' preview.example.com'],
    'trailing newline' => ["preview.example.com\n"],
    'comma-separated list' => ['kjkce.playstudeo.in,pmctquest.playstudeo.in'],
    'space-separated list' => ['kjkce.playstudeo.in pmctquest.playstudeo.in'],
    'wildcard' => ['*.playstudeo.in'],
    'scheme' => ['https://preview.example.com'],
    'port' => ['preview.example.com:8443'],
    'path' => ['preview.example.com/admin'],
    'userinfo' => ['user@preview.example.com'],
    'bracketed ipv6' => ['[::1]'],
    'empty label' => ['a..b.com'],
    'leading hyphen' => ['-bad.example.com'],
    'trailing hyphen' => ['bad-.example.com'],
]);

it('matches the raw host header case-insensitively without port against the configured preview host', function (string $rawHost, bool $expected) {
    expect(PreviewHost::matches($rawHost, 'pmctquest.playstudeo.in'))->toBe($expected);
})->with([
    'exact match' => ['pmctquest.playstudeo.in', true],
    'upper case with port and trailing dot' => ['PMCTQUEST.PLAYSTUDEO.IN.:443', true],
    'wrong subdomain' => ['kjkce.playstudeo.in', false],
    'suffix trick' => ['evilpmctquest.playstudeo.in', false],
    'empty host' => ['', false],
    'broken ipv6 header' => ['[::1', false],
]);

it('refuses to match any raw host header when the configured preview host itself is invalid', function () {
    expect(PreviewHost::matches('kjkce.playstudeo.in', '*.playstudeo.in'))->toBeFalse()
        ->and(PreviewHost::matches('kjkce.playstudeo.in', 'kjkce.playstudeo.in,pmctquest.playstudeo.in'))->toBeFalse();
});
