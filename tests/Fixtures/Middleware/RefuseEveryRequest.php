<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Tests\Fixtures\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A middleware of the `web` group that refuses before the route runs, as Identity's middleware does for a suspended user.
 */
final class RefuseEveryRequest
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort(403, 'Refused by a middleware of the group');
    }
}
