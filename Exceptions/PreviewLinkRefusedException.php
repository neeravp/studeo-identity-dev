<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Exceptions;

use RuntimeException;

final class PreviewLinkRefusedException extends RuntimeException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function forEnvironment(string $environment, string $command): self
    {
        return new self(
            "{$command} refuses to run in the \"{$environment}\" environment. It mints signed preview links only in the \"preview\" environment. "
            .'Run it with APP_ENV=preview on the configured preview application.'
        );
    }

    public static function forInactiveConfiguration(string $command): self
    {
        return new self(
            "{$command} cannot mint a preview link because preview mode is inactive. "
            .'Configure a non-blank app.key, a valid single hostname in IDENTITY_DEV_PREVIEW_HOST, and a secret of at least 32 characters in IDENTITY_DEV_PREVIEW_SECRET.'
        );
    }

    public static function forInvalidExpiry(string $value): self
    {
        return new self(
            "Invalid --expires value \"{$value}\". Preview links accept only 1d, 2d, or 3d. "
            .'Re-run the command with --expires=1d, --expires=2d, or --expires=3d.'
        );
    }
}
