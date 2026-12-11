<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

use Illuminate\Support\Facades\Date;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Mints and verifies host-bound, time-bounded HMAC-SHA256 preview link grants and aligned HttpOnly preview cookies.
 */
final readonly class PreviewGate
{
    public const string HTTPS_COOKIE_NAME = '__Host-identity_dev_preview';

    public const string HTTP_COOKIE_NAME = 'identity_dev_preview';

    private const string LINK_SCOPE = 'identity-dev:preview-link:v1';

    private const string COOKIE_SCOPE = 'identity-dev:preview-cookie:v1';

    private const int SECONDS_PER_DAY = 86400;

    private const string GRANT_PATTERN = '/^([1-9][0-9]*)\.([0-9a-f]{64})$/D';

    public function __construct(
        public PreviewConfig $config,
        private string $appKey,
    ) {}

    public function cookieName(bool $isSecure): string
    {
        return $isSecure ? self::HTTPS_COOKIE_NAME : self::HTTP_COOKIE_NAME;
    }

    public function allowsHost(string $rawHostHeader): bool
    {
        return PreviewHost::matches($rawHostHeader, $this->config->host);
    }

    public function mintLinkGrant(int $days, ?int $now = null): string
    {
        $this->ensureValidDays($days);
        $expiresAt = $this->currentTimestamp($now) + ($days * self::SECONDS_PER_DAY);

        return "{$expiresAt}.".$this->sign(self::LINK_SCOPE, $expiresAt);
    }

    public function mintLinkUrl(int $days, string $scheme = 'https', ?int $now = null): string
    {
        $grant = $this->mintLinkGrant($days, $now);

        return "{$scheme}://{$this->config->host}/identity-dev/unlock#grant={$grant}";
    }

    public function verifyLinkGrant(string $grant, ?int $now = null): ?int
    {
        return $this->verifyScopedGrant(self::LINK_SCOPE, $grant, $now);
    }

    public function mintCookieGrant(int $expiresAt): string
    {
        return "{$expiresAt}.".$this->sign(self::COOKIE_SCOPE, $expiresAt);
    }

    public function verifyCookieGrant(string $grant, ?int $now = null): ?int
    {
        return $this->verifyScopedGrant(self::COOKIE_SCOPE, $grant, $now);
    }

    public function remainingSeconds(int $expiresAt, ?int $now = null): int
    {
        return max(0, $expiresAt - $this->currentTimestamp($now));
    }

    public function makeCookie(int $expiresAt, bool $isSecure, ?int $now = null): Cookie
    {
        $cookieExpire = $now === null
            ? $expiresAt
            : Date::now()->unix() + $this->remainingSeconds($expiresAt, $now);

        return Cookie::create(
            name: $this->cookieName($isSecure),
            value: $this->mintCookieGrant($expiresAt),
            expire: $cookieExpire,
            path: '/',
            domain: null,
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }

    public function expireCookie(bool $isSecure): Cookie
    {
        return Cookie::create(
            name: $this->cookieName($isSecure),
            value: '',
            expire: 1,
            path: '/',
            domain: null,
            secure: $isSecure,
            httpOnly: true,
            raw: false,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }

    private function verifyScopedGrant(string $scope, string $grant, ?int $now): ?int
    {
        $parsed = $this->parseGrant($grant);

        if ($parsed === null) {
            return null;
        }

        [$expiresAt, $signature] = $parsed;

        if (! $this->isWithinWindow($expiresAt, $this->currentTimestamp($now))) {
            return null;
        }

        $expected = $this->sign($scope, $expiresAt);

        return hash_equals($expected, $signature) ? $expiresAt : null;
    }

    /**
     * @return array{0: int, 1: string}|null
     */
    private function parseGrant(string $grant): ?array
    {
        if (preg_match(self::GRANT_PATTERN, trim($grant), $match) !== 1) {
            return null;
        }

        return [(int) $match[1], $match[2]];
    }

    private function isWithinWindow(int $expiresAt, int $currentNow): bool
    {
        return $expiresAt > $currentNow
            && ($expiresAt - $currentNow) <= (PreviewConfig::MAX_EXPIRY_DAYS * self::SECONDS_PER_DAY);
    }

    private function ensureValidDays(int $days): void
    {
        if (! $this->isValidDayCount($days)) {
            throw new InvalidArgumentException('Preview link lifetime must be between 1 and 3 days.');
        }
    }

    private function isValidDayCount(int $days): bool
    {
        return $days >= PreviewConfig::MIN_EXPIRY_DAYS && $days <= PreviewConfig::MAX_EXPIRY_DAYS;
    }

    private function currentTimestamp(?int $now): int
    {
        return $now ?? Date::now()->unix();
    }

    private function sign(string $scope, int $expiresAt): string
    {
        $payload = "{$scope}|{$this->config->host}|{$expiresAt}";

        return hash_hmac('sha256', $payload, $this->config->secret.'|'.$this->appKey);
    }
}
