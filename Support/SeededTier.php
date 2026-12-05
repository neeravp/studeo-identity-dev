<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * The kinds of seeded user that carry a rank of Identity's role hierarchy.
 */
enum SeededTier: string
{
    case Owner = 'owner';
    case GlobalAdmin = 'global_admin';
    case DomainAdmin = 'domain_admin';
    case Ordinary = 'ordinary';
}
