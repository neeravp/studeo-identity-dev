<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Http\Request;
use Studeo\IdentityDev\Support\LocalRequestHost;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 403 to a request that does not come from this machine, or was not made to a name that only this machine answers. It reads the connection and the
 * raw `Host` header, not the address or host that a proxy header claims.
 */
final class RefuseNonLocalRequest
{
    private const string REFUSAL = 'The toolbar answers requests from this machine only, made to localhost, an address of this machine, or a name under .localhost or .test. '
        .'Open the site that way, or remove the registration of the development provider.';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! LocalRequestHost::allows($this->server($request, 'REMOTE_ADDR'), $this->server($request, 'HTTP_HOST'))) {
            abort(403, self::REFUSAL);
        }

        return $next($request);
    }

    private function server(Request $request, string $key): string
    {
        $value = $request->server->get($key);

        return is_string($value) ? $value : '';
    }
}
