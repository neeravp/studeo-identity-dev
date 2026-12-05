<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class NotLocalEnvironmentException extends RuntimeException
{
    public function __construct(string $environment, string $provider)
    {
        parent::__construct(
            "studeo/identity-dev refuses to boot in the \"{$environment}\" environment. It runs only in the \"local\" environment. "
            ."Register {$provider} by hand inside a block that runs only there (if (\$this->app->environment('local')) { ... }), "
            .'and install the package as a development dependency, so that a production build does not contain it.'
        );
    }
}
