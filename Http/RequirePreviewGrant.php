<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses preview toolbar and lock requests with 404 before session start unless the request matches the single preview host and holds a valid non-expired preview cookie.
 */
final readonly class RequirePreviewGrant
{
    public function __construct(private PreviewRequest $preview) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->preview->hasValidGrant($request)) {
            abort(404);
        }

        return $next($request);
    }
}
