<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses preview unlock requests with 404 unless the raw HTTP Host header matches the configured single preview hostname.
 */
final readonly class RequirePreviewHost
{
    public function __construct(private PreviewRequest $preview) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->preview->allowsHost($request)) {
            abort(404);
        }

        return $next($request);
    }
}
