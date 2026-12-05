<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * What counts as an address of this machine, in one place for the database rule (where the package writes) and the request rule (who may use the toolbar).
 * The rules around it differ, the address test does not.
 */
final class Loopback
{
    /**
     * `::1` or an IPv4 address in `127.0.0.0/8`, with or without the brackets of a URL.
     */
    public static function isAddress(string $address): bool
    {
        $address = trim($address, '[]');

        return $address === '::1' || self::isIpv4Loopback($address);
    }

    /**
     * An address as a socket reports it for a connection that arrived on this machine: a loopback address, also as an IPv4 address mapped into IPv6.
     */
    public static function isPeer(string $address): bool
    {
        $address = strtolower(trim($address, '[]'));

        return self::isAddress($address) || (str_starts_with($address, '::ffff:') && self::isIpv4Loopback(substr($address, 7)));
    }

    private static function isIpv4Loopback(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($address, '127.');
    }
}
