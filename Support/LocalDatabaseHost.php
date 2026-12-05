<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * Whether a database connection points at this machine, read from the configuration of the connection as an array (after the framework has parsed a URL).
 * Local is the loopback (localhost, 127.0.0.0/8, ::1), a socket, a directory of sockets, or a SQLite file. Anything else, a container's service name
 * included, is remote: a name that merely resolves to this machine cannot be told from one that does not.
 */
final class LocalDatabaseHost
{
    private const string NO_HOST = '(no host)';

    /**
     * Every host of the connection, the read and write hosts included, that is not this machine; `(no host)` when it names none and no socket.
     *
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    public static function remoteHosts(array $config): array
    {
        if (($config['driver'] ?? null) === 'sqlite') {
            return [];
        }

        $hosts = self::hostsOf($config);

        if ($hosts === []) {
            return self::hasSocket($config) ? [] : [self::NO_HOST];
        }

        return array_values(array_unique(array_filter($hosts, fn (string $host): bool => ! self::isLocal($host))));
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    private static function hostsOf(array $config): array
    {
        $hosts = self::hostsIn($config);

        foreach (['read', 'write'] as $side) {
            foreach (self::sectionsOf($config[$side] ?? null) as $section) {
                $hosts = [...$hosts, ...self::hostsIn($section)];
            }
        }

        return $hosts;
    }

    /**
     * A section of read or write hosts is one set of options or a list of them.
     *
     * @return list<array<array-key, mixed>>
     */
    private static function sectionsOf(mixed $section): array
    {
        if (! is_array($section)) {
            return [];
        }

        return isset($section[0]) ? array_values(array_filter($section, is_array(...))) : [$section];
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    private static function hostsIn(array $config): array
    {
        $named = is_array($config['host'] ?? null) ? $config['host'] : [$config['host'] ?? null];
        $hosts = [];

        foreach ($named as $host) {
            $hosts[] = is_string($host) ? strtolower(trim($host)) : '';
        }

        return array_values(array_filter($hosts, fn (string $host): bool => $host !== ''));
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private static function hasSocket(array $config): bool
    {
        return is_string($config['unix_socket'] ?? null) && $config['unix_socket'] !== '';
    }

    private static function isLocal(string $host): bool
    {
        $host = trim($host, '[]');

        return $host === 'localhost' || str_starts_with($host, '/') || Loopback::isAddress($host);
    }
}
