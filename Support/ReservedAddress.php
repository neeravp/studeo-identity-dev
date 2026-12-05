<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * The address that a sanitised user gets: the key of the user under the reserved domain. Every kind of key (integer, UUID, ULID) is lower case letters,
 * digits and hyphens, so the address always meets the pattern that the seeder uses for a local part.
 */
final class ReservedAddress
{
    public static function forKey(int|string $key): string
    {
        return strtolower((string) $key).'@'.SeededUser::DOMAIN;
    }

    public static function isReserved(string $email): bool
    {
        $at = strrpos($email, '@');

        return $at !== false && $at > 0 && strtolower(substr($email, $at + 1)) === SeededUser::DOMAIN;
    }
}
