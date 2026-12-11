<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Illuminate\Http\Request;
use Studeo\IdentityDev\Support\PreviewGate;

/**
 * Evaluates incoming HTTP requests against the configured single preview host and unencrypted HttpOnly preview cookie grant.
 */
final readonly class PreviewRequest
{
    public function __construct(public PreviewGate $gate) {}

    public function allowsHost(Request $request): bool
    {
        return $this->gate->allowsHost($this->rawHost($request));
    }

    public function hasValidGrant(Request $request): bool
    {
        if (! $this->allowsHost($request)) {
            return false;
        }

        $cookie = $request->cookies->get($this->gate->cookieName($request->isSecure()));

        return is_string($cookie) && $this->gate->verifyCookieGrant($cookie) !== null;
    }

    private function rawHost(Request $request): string
    {
        $host = $request->server->get('HTTP_HOST');

        return is_string($host) ? $host : '';
    }
}
