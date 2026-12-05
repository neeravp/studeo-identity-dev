<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use InvalidArgumentException;

final class InvalidSeededUserException extends InvalidArgumentException
{
    public function __construct(string $localPart)
    {
        parent::__construct(
            "The seeded user \"{$localPart}\" has no valid local part. The address of a seeded user is the local part under the reserved domain identity-dev.test, "
            .'and the local part is lower case letters, digits, dots, hyphens and underscores, starting with a letter or a digit, for example "editor".'
        );
    }
}
