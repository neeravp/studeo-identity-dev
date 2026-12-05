<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class RealOwnerExistsException extends RuntimeException
{
    public function __construct(string $ownerRole)
    {
        parent::__construct(
            "The owner role \"{$ownerRole}\" is held by a user whose address is not under identity-dev.test, so the seeder did not make that owner and writes nothing. "
            .'The seeder acts as the seeded owner and never as a real one. Seed an empty database, for example with "php artisan migrate:fresh --seed", '
            .'sanitise a copy of the real database with "php artisan identity-dev:sanitize", which moves every user under the reserved domain, '
            .'or give the owner role to a seeded user first.'
        );
    }
}
