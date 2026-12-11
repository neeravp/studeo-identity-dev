<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\PreviewConfig;

it('builds active preview config when secret meets minimum length and host is a valid single hostname', function () {
    $secret = str_repeat('a', 32);
    $config = PreviewConfig::fromValues("  {$secret}  ", 'Preview.Example.COM.');

    expect(PreviewConfig::MIN_SECRET_LENGTH)->toBe(32)
        ->and($config)->not->toBeNull()
        ->and($config?->secret)->toBe($secret)
        ->and($config?->host)->toBe('preview.example.com');
});

it('returns null when secret or host is missing, short, or invalid', function (mixed $secret, mixed $host) {
    expect(PreviewConfig::fromValues($secret, $host))->toBeNull();
})->with([
    'missing secret' => [null, 'preview.example.com'],
    'short secret' => [str_repeat('a', 31), 'preview.example.com'],
    'padded short secret' => ['   '.str_repeat('a', 31).'   ', 'preview.example.com'],
    'non-string secret' => [1234567890, 'preview.example.com'],
    'missing host' => [str_repeat('a', 32), null],
    'wildcard host' => [str_repeat('a', 32), '*.example.com'],
    'multi-host string' => [str_repeat('a', 32), 'a.example.com,b.example.com'],
]);

it('builds active preview config from a config array or returns null when incomplete', function () {
    $secret = str_repeat('s', PreviewConfig::MIN_SECRET_LENGTH);

    expect(PreviewConfig::fromArray(['secret' => $secret, 'host' => 'pmctquest.playstudeo.in']))->not->toBeNull()
        ->and(PreviewConfig::fromArray(['secret' => $secret]))->toBeNull()
        ->and(PreviewConfig::fromArray('invalid'))->toBeNull();
});

it('parses strictly one to three day expiry specifications and rejects all others', function (string $spec, ?int $expected) {
    expect(PreviewConfig::parseExpiryDays($spec))->toBe($expected);
})->with([
    '1d' => ['1d', 1],
    '2d' => ['2d', 2],
    '3d' => ['3d', 3],
    'upper case trimmed' => [' 2D ', 2],
    'zero days' => ['0d', null],
    'four days' => ['4d', null],
    'seven days' => ['7d', null],
    'negative' => ['-1d', null],
    'hours' => ['24h', null],
    'bare number' => ['1', null],
    'empty' => ['', null],
    'trailing newline' => ["1d\n", null],
]);
