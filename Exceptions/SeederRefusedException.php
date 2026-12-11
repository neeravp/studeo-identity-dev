<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class SeederRefusedException extends RuntimeException
{
    public function __construct(string $environment, string $seeder)
    {
        parent::__construct(
            "{$seeder} refuses to seed in the \"{$environment}\" environment. It runs only in the \"local\" environment (with debug on) or an active \"preview\" environment. "
            .'Run it in "local" or "preview" only, call it from the seeder of the host inside a block that runs only there, '
            .'and install the package as a development dependency, so that a production build does not contain it.'
        );
    }
}
