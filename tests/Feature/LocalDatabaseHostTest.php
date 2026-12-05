<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\LocalDatabaseHost;

it('finds no remote host in a connection that points at this machine', function (array $config) {
    expect(LocalDatabaseHost::remoteHosts($config))->toBe([]);
})->with([
    'the loopback address' => [['driver' => 'pgsql', 'host' => '127.0.0.1']],
    'localhost' => [['driver' => 'mysql', 'host' => 'localhost']],
    'localhost in capitals' => [['driver' => 'mysql', 'host' => 'LOCALHOST']],
    'the IPv6 loopback' => [['driver' => 'pgsql', 'host' => '::1']],
    'the IPv6 loopback in brackets' => [['driver' => 'pgsql', 'host' => '[::1]']],
    'another address of 127.0.0.0/8' => [['driver' => 'mysql', 'host' => '127.0.1.1']],
    'a list of local hosts' => [['driver' => 'pgsql', 'host' => ['127.0.0.1', 'localhost']]],
    'a socket and no host' => [['driver' => 'mysql', 'unix_socket' => '/tmp/mysql.sock']],
    'a socket and an empty host' => [['driver' => 'mysql', 'host' => '', 'unix_socket' => '/tmp/mysql.sock']],
    'a socket directory as the host of Postgres' => [['driver' => 'pgsql', 'host' => '/var/run/postgresql']],
    'a SQLite file' => [['driver' => 'sqlite', 'database' => '/tmp/app.sqlite']],
    'SQLite in memory' => [['driver' => 'sqlite', 'database' => ':memory:']],
    'local read and write hosts' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'read' => ['host' => 'localhost'], 'write' => ['host' => '127.0.0.1']]],
    'a read section without a host' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'read' => ['username' => 'reader']]],
]);

it('names every host that is not this machine', function (array $config, array $remote) {
    expect(LocalDatabaseHost::remoteHosts($config))->toBe($remote);
})->with([
    'a name on the network' => [['driver' => 'mysql', 'host' => 'db.example.com'], ['db.example.com']],
    'a private address' => [['driver' => 'pgsql', 'host' => '10.0.0.5'], ['10.0.0.5']],
    'a name that the Docker host answers to' => [['driver' => 'mysql', 'host' => 'host.docker.internal'], ['host.docker.internal']],
    'a service name of a container setup' => [['driver' => 'mysql', 'host' => 'mysql'], ['mysql']],
    'a name that begins like the loopback address' => [['driver' => 'mysql', 'host' => '127.0.0.1.example.com'], ['127.0.0.1.example.com']],
    'a name that begins like localhost' => [['driver' => 'mysql', 'host' => 'localhost.example.com'], ['localhost.example.com']],
    'the unspecified address' => [['driver' => 'pgsql', 'host' => '0.0.0.0'], ['0.0.0.0']],
    'a remote host among local ones' => [['driver' => 'pgsql', 'host' => ['127.0.0.1', 'db.example.com']], ['db.example.com']],
    'a remote host and a socket' => [['driver' => 'mysql', 'host' => 'db.example.com', 'unix_socket' => '/tmp/mysql.sock'], ['db.example.com']],
    'a remote read host' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'read' => ['host' => 'replica.example.com']], ['replica.example.com']],
    'a remote write host' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'write' => ['host' => 'primary.example.com']], ['primary.example.com']],
    'a list of read sections' => [['driver' => 'mysql', 'read' => [['host' => 'a.example.com'], ['host' => '127.0.0.1'], ['host' => 'b.example.com']]], ['a.example.com', 'b.example.com']],
    'the same remote host twice' => [['driver' => 'mysql', 'host' => 'db.example.com', 'read' => ['host' => 'db.example.com']], ['db.example.com']],
]);

it('refuses a connection that names no host and no socket', function (array $config) {
    expect(LocalDatabaseHost::remoteHosts($config))->toBe(['(no host)']);
})->with([
    'no host at all' => [['driver' => 'pgsql']],
    'an empty host' => [['driver' => 'mysql', 'host' => '']],
    'a host that is not text' => [['driver' => 'mysql', 'host' => null]],
]);
