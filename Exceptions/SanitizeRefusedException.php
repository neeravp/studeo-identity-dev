<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class SanitizeRefusedException extends RuntimeException
{
    public function __construct(string $environment, string $command)
    {
        parent::__construct(
            "{$command} refuses to run in the \"{$environment}\" environment. It rewrites every user of the database and deletes sessions and tokens, "
            .'so it runs only in the "local" environment, on a copy of the data on your own machine. '
            .'Run it in "local", with the package installed as a development dependency.'
        );
    }
}
