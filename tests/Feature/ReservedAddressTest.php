<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\ReservedAddress;

it('builds the address of a user from the key, for an integer, a UUID and a ULID key', function (int|string $key, string $address) {
    expect(ReservedAddress::forKey($key))->toBe($address);
})->with([
    'an integer key' => [42, '42@identity-dev.test'],
    'an integer key as a string' => ['7', '7@identity-dev.test'],
    'a UUID key' => ['0198a3c2-5d7e-7c1b-9f44-3a2b1c0d9e8f', '0198a3c2-5d7e-7c1b-9f44-3a2b1c0d9e8f@identity-dev.test'],
    'a ULID key' => ['01k8dewkm0z9bv9c82bytaw10w', '01k8dewkm0z9bv9c82bytaw10w@identity-dev.test'],
]);

it('writes a key in capitals in lower case', function () {
    expect(ReservedAddress::forKey('01K8DEWKM0Z9BV9C82BYTAW10W'))->toBe('01k8dewkm0z9bv9c82bytaw10w@identity-dev.test')
        ->and(ReservedAddress::forKey('0198A3C2-5D7E-7C1B-9F44-3A2B1C0D9E8F'))->toBe('0198a3c2-5d7e-7c1b-9f44-3a2b1c0d9e8f@identity-dev.test');
});

it('gives an address that the pattern of the seeder accepts and that fits the address column', function (int|string $key) {
    $address = ReservedAddress::forKey($key);
    $localPart = explode('@', $address)[0];

    expect(preg_match('/^[a-z0-9][a-z0-9._-]*$/', $localPart))->toBe(1)
        ->and(strlen($localPart))->toBeLessThanOrEqual(64)
        ->and(strlen($address))->toBeLessThanOrEqual(255);
})->with([42, '0198a3c2-5d7e-7c1b-9f44-3a2b1c0d9e8f', '01k8dewkm0z9bv9c82bytaw10w']);

it('knows an address under the reserved domain, in any case, and no other', function (string $address, bool $reserved) {
    expect(ReservedAddress::isReserved($address))->toBe($reserved);
})->with([
    'a built address' => ['42@identity-dev.test', true],
    'a seeded address' => ['owner@identity-dev.test', true],
    'capitals' => ['Owner@Identity-Dev.Test', true],
    'a real address' => ['jane@example.org', false],
    'the domain as a subdomain of another' => ['jane@identity-dev.test.example.org', false],
    'a longer domain that ends alike' => ['jane@notidentity-dev.test', false],
    'the domain in the local part' => ['identity-dev.test@example.org', false],
    'no local part' => ['@identity-dev.test', false],
    'no address' => ['', false],
]);
