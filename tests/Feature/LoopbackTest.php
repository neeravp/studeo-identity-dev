<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\Loopback;

it('knows the addresses of this machine, with or without brackets', function (string $address) {
    expect(Loopback::isAddress($address))->toBeTrue();
})->with(['127.0.0.1', '127.0.1.1', '127.255.255.254', '::1', '[::1]']);

it('does not take any other address or name for this machine', function (string $address) {
    expect(Loopback::isAddress($address))->toBeFalse();
})->with(['128.0.0.1', '126.255.255.255', '10.0.0.5', '0.0.0.0', '127.0.0', '127.0.0.1.evil.com', 'localhost', '::2', '::ffff:127.0.0.1', '', '1270.0.0.1']);

it('takes the address mapped into IPv6 for a peer of this machine', function (string $address) {
    expect(Loopback::isPeer($address))->toBeTrue();
})->with(['127.0.0.1', '::1', '[::1]', '::ffff:127.0.0.1', '::FFFF:127.1.2.3']);

it('does not take a mapped address of another machine for a peer of this machine', function (string $address) {
    expect(Loopback::isPeer($address))->toBeFalse();
})->with(['::ffff:10.0.0.5', '::ffff:128.0.0.1', '::ffff:', '::ffff:localhost', '172.18.0.1', '203.0.113.5', '']);
