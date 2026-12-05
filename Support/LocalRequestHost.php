<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * Whether a request comes from this machine and was made to a name that only this machine answers. Both must hold: the peer is the address of the
 * connection itself (never an address that a header claims), and the host is the raw `Host` header (never one that a proxy header replaces). A page that a
 * stranger's name sends to this machine carries the stranger's name, and a public name can never be `localhost`, an address of this machine, or end in
 * `.localhost` or `.test`, which the standards reserve; the local tools of development (Herd, Valet) serve every site under `.test`.
 */
final class LocalRequestHost
{
    public static function allows(string $peer, string $hostHeader): bool
    {
        return Loopback::isPeer($peer) && self::isLocalName(self::nameOf($hostHeader));
    }

    /**
     * The host of a `Host` header: no port, lower case, no trailing dot. An IPv6 address keeps its brackets; a header that is broken gives an empty name.
     */
    public static function nameOf(string $hostHeader): string
    {
        $host = strtolower(trim($hostHeader));

        return rtrim(str_starts_with($host, '[') ? self::bracketed($host) : explode(':', $host, 2)[0], '.');
    }

    private static function bracketed(string $host): string
    {
        $end = strpos($host, ']');

        return $end === false ? '' : substr($host, 0, $end + 1);
    }

    private static function isLocalName(string $name): bool
    {
        return $name === 'localhost' || str_ends_with($name, '.localhost') || str_ends_with($name, '.test') || Loopback::isAddress($name);
    }
}
