<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * Validated, fail-closed preview configuration holding the server signing secret and single allowed hostname.
 */
final readonly class PreviewConfig
{
    public const int MIN_SECRET_LENGTH = 32;

    public const int MIN_EXPIRY_DAYS = 1;

    public const int MAX_EXPIRY_DAYS = 3;

    private const string EXPIRY_PATTERN = '/^([1-3])d$/D';

    private function __construct(
        public string $secret,
        public string $host,
    ) {}

    public static function fromValues(mixed $secret, mixed $host): ?self
    {
        if (! self::hasValidSecret($secret) || ! self::hasValidHost($host)) {
            return null;
        }

        /** @var string $secret */
        /** @var string $host */
        return new self(trim($secret), PreviewHost::normalize($host));
    }

    public static function fromArray(mixed $config): ?self
    {
        if (! is_array($config)) {
            return null;
        }

        return self::fromValues($config['secret'] ?? null, $config['host'] ?? null);
    }

    public static function parseExpiryDays(string $spec): ?int
    {
        if (preg_match('/[\r\n]/', $spec) === 1) {
            return null;
        }

        $normalized = strtolower(trim($spec));

        if (preg_match(self::EXPIRY_PATTERN, $normalized, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    private static function hasValidSecret(mixed $secret): bool
    {
        return is_string($secret) && strlen(trim($secret)) >= self::MIN_SECRET_LENGTH;
    }

    private static function hasValidHost(mixed $host): bool
    {
        return is_string($host) && PreviewHost::isValid($host);
    }
}
