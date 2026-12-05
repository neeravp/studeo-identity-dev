<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * One user of the seeder, as data: who they are, which tier they hold, and in which state the seeder leaves them. The address is always the local part
 * under the reserved domain, and every seeded user has the same known password.
 */
final readonly class SeededUser
{
    public const string DOMAIN = 'identity-dev.test';

    /**
     * What a local part may be, so that every address under the domain is one that the toolbar can name and the seeder can make.
     */
    public const string LOCAL_PART_PATTERN = '/^[a-z0-9][a-z0-9._-]*$/D';

    public const string PASSWORD = 'Local-dev-seed-pass-7421';

    private const string ROLE_PREFIX = 'identity-dev-';

    /**
     * @param  list<string>  $roles  the roles of the host, besides the role of the tier
     */
    private function __construct(
        public string $localPart,
        public string $name,
        public SeededTier $tier,
        public ?string $domain,
        public bool $verified,
        public bool $suspended,
        public array $roles,
    ) {}

    public static function owner(): self
    {
        return new self('owner', 'Dev Owner', SeededTier::Owner, null, true, false, []);
    }

    public static function globalAdmin(): self
    {
        return new self('global-admin', 'Dev Global Admin', SeededTier::GlobalAdmin, null, true, false, []);
    }

    public static function domainAdmin(string $domain): self
    {
        $hyphenated = str_replace('_', '-', $domain);

        return new self("domain-admin-{$hyphenated}", "Dev Domain Admin ({$domain})", SeededTier::DomainAdmin, $domain, true, false, []);
    }

    public static function ordinary(string $localPart, string $name): self
    {
        return new self($localPart, $name, SeededTier::Ordinary, null, true, false, []);
    }

    public function asUnverified(): self
    {
        return new self($this->localPart, $this->name, $this->tier, $this->domain, false, $this->suspended, $this->roles);
    }

    public function asSuspended(): self
    {
        return new self($this->localPart, $this->name, $this->tier, $this->domain, $this->verified, true, $this->roles);
    }

    public function withRoles(string ...$slugs): self
    {
        return new self($this->localPart, $this->name, $this->tier, $this->domain, $this->verified, $this->suspended, array_values($slugs));
    }

    public function email(): string
    {
        return $this->localPart.'@'.self::DOMAIN;
    }

    /**
     * What the toolbar shows beside the user: the state when the user is suspended or unverified, otherwise the tier.
     */
    public function label(): string
    {
        return match (true) {
            $this->suspended => 'Suspended',
            ! $this->verified => 'Unverified',
            default => $this->tierLabel(),
        };
    }

    private function tierLabel(): string
    {
        return match ($this->tier) {
            SeededTier::Owner => 'Owner',
            SeededTier::GlobalAdmin => 'Global admin',
            SeededTier::DomainAdmin => 'Domain admin ('.$this->domain.')',
            SeededTier::Ordinary => 'User',
        };
    }

    /**
     * The slug of the role that the seeder makes for the tier, or null for a tier that needs none (the owner role is Identity's own).
     */
    public function tierRoleSlug(): ?string
    {
        return match ($this->tier) {
            SeededTier::GlobalAdmin => self::ROLE_PREFIX.'global-admin',
            SeededTier::DomainAdmin => self::ROLE_PREFIX.'domain-admin-'.str_replace('_', '-', (string) $this->domain),
            SeededTier::Owner, SeededTier::Ordinary => null,
        };
    }
}
