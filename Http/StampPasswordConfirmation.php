<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the password as confirmed a moment ago on every request that has a session, under the key that Laravel's password confirmation reads, so
 * the routes of Identity that ask for the password again find it fresh. A request without a session is passed on untouched: it can never confirm,
 * and Identity answers it as it always did.
 */
final class StampPasswordConfirmation
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            $request->session()->put('auth.password_confirmed_at', Date::now()->unix());
        }

        return $next($request);
    }
}
