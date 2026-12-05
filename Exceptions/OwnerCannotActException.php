<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class OwnerCannotActException extends RuntimeException
{
    public function __construct(string $model)
    {
        parent::__construct(
            "The seeder acts as the seeded owner, but the user model {$model} does not implement Illuminate\\Contracts\\Auth\\Authenticatable, "
            .'which the Actions of Identity need from the user who acts. Make the user model of the host extend Illuminate\\Foundation\\Auth\\User or implement the contract.'
        );
    }
}
