<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

/**
 * The guard that `fortify.guard` names has no `login()`, so the toolbar cannot sign anyone in through it.
 */
final class GuardCannotSignInException extends RuntimeException
{
    public function __construct(string $guard)
    {
        parent::__construct(
            "The guard \"{$guard}\" that fortify.guard names cannot sign a user in: the toolbar needs a session guard. "
            .'Set fortify.guard to a guard with the session driver, or remove the registration of the development provider.',
        );
    }
}
