<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * Normalizes and validates the single preview hostname and compares it against the raw HTTP Host header (never forwarded headers).
 */
final class PreviewHost
{
    private const int MAX_LENGTH = 253;

    private const string HOSTNAME_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D';

    public static function normalize(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    public static function isValid(string $host): bool
    {
        if (preg_match('/\s/', $host) === 1) {
            return false;
        }

        $normalized = self::normalize($host);

        return self::isValidLength($normalized) && preg_match(self::HOSTNAME_PATTERN, $normalized) === 1;
    }

    public static function matches(string $rawHostHeader, string $configuredHost): bool
    {
        if (! self::isValid($configuredHost)) {
            return false;
        }

        $requestHost = LocalRequestHost::nameOf($rawHostHeader);

        return self::isMatchingNonEmptyHost($requestHost, self::normalize($configuredHost));
    }

    private static function isValidLength(string $normalized): bool
    {
        $length = strlen($normalized);

        return $length >= 1 && $length <= self::MAX_LENGTH;
    }

    private static function isMatchingNonEmptyHost(string $requestHost, string $expectedHost): bool
    {
        return $requestHost !== '' && $requestHost === $expectedHost;
    }
}
