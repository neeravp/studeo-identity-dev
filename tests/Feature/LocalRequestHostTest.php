<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\LocalRequestHost;

it('allows a request from this machine to a name that only this machine can answer', function (string $peer, string $host) {
    expect(LocalRequestHost::allows($peer, $host))->toBeTrue();
})->with([
    'localhost with a port' => ['127.0.0.1', 'localhost:8000'],
    'localhost without a port' => ['127.0.0.1', 'localhost'],
    'the loopback address with a port' => ['127.0.0.1', '127.0.0.1:80'],
    'another address of 127.0.0.0/8' => ['127.0.0.1', '127.0.1.1'],
    'the IPv6 loopback with a port' => ['127.0.0.1', '[::1]:8000'],
    'the IPv6 loopback from an IPv6 peer' => ['::1', '[::1]'],
    'a .test name' => ['127.0.0.1', 'myapp.test'],
    'a deep .test name with a port' => ['127.0.0.1', 'admin.myapp.test:8443'],
    'a .localhost name' => ['127.0.0.1', 'a.b.localhost:8080'],
    'capitals and a trailing dot' => ['127.0.0.1', 'MyApp.TEST.'],
    'a mapped peer' => ['::ffff:127.0.0.1', 'localhost'],
]);

it('refuses a name that a stranger could make point at this machine', function (string $host) {
    expect(LocalRequestHost::allows('127.0.0.1', $host))->toBeFalse();
})->with([
    'a public name' => ['evil.example'],
    'localhost inside a public name' => ['localhost.evil.com'],
    'an address inside a public name' => ['127.0.0.1.evil.com'],
    'test inside a public name' => ['evil.test.com'],
    'the bare word test' => ['test'],
    'a name that only ends alike' => ['nottest'],
    'a name that only ends alike, localhost' => ['notlocalhost'],
    'another top-level domain' => ['my.dev'],
    'a private address' => ['10.0.0.5'],
    'the unspecified address' => ['0.0.0.0'],
    'an empty host' => [''],
    'a broken IPv6 host' => ['[::1'],
    'a host with only a port' => [':8000'],
    'a user in the host' => ['user@localhost'],
]);

it('refuses a peer that is not this machine, whatever the name', function (string $peer) {
    expect(LocalRequestHost::allows($peer, 'localhost'))->toBeFalse()
        ->and(LocalRequestHost::allows($peer, 'myapp.test'))->toBeFalse();
})->with(['a container bridge' => ['172.18.0.1'], 'a private address' => ['10.1.2.3'], 'a public address' => ['203.0.113.5'], 'no peer' => ['']]);

it('gives the name of the host without the port, in lower case and without a trailing dot', function (string $header, string $name) {
    expect(LocalRequestHost::nameOf($header))->toBe($name);
})->with([
    ['LocalHost:8000', 'localhost'],
    ['[::1]:8000', '[::1]'],
    ['[::1]', '[::1]'],
    ['myapp.test.', 'myapp.test'],
    ['myapp.test', 'myapp.test'],
    [' myapp.test ', 'myapp.test'],
    ['[::1', ''],
]);
