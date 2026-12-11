<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class NotPreviewEnvironmentException extends RuntimeException
{
    public function __construct(string $environment, string $provider)
    {
        parent::__construct(
            "studeo/identity-dev preview mode refuses to boot in the \"{$environment}\" environment. It runs only in the \"preview\" environment. "
            ."Register {$provider} by hand inside a block that runs only there (if (\$this->app->environment('preview')) { ... }), "
            .'and install the package as a development dependency, so that a production build does not contain it.'
        );
    }
}
