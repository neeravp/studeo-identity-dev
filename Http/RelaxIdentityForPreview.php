<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Studeo\IdentityDev\Support\ReservedAddress;
use Symfony\Component\HttpFoundation\Response;

/**
 * Relaxes second-factor, email-verification, and password-confirmation gates strictly per request when the visitor holds a valid preview cookie and any authenticated user belongs to the reserved domain, restoring configuration in finally.
 */
final readonly class RelaxIdentityForPreview
{
    public function __construct(
        private PreviewRequest $preview,
        private Repository $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldRelax($request)) {
            return $next($request);
        }

        return $this->runRelaxed($request, $next);
    }

    private function shouldRelax(Request $request): bool
    {
        return $this->preview->hasValidGrant($request) && $this->isReservedUser($request);
    }

    private function isReservedUser(Request $request): bool
    {
        $user = $this->resolveUser($request);

        if ($user === null) {
            return true;
        }

        $email = data_get($user, 'email');

        return is_string($email) && ReservedAddress::isReserved($email);
    }

    private function resolveUser(Request $request): mixed
    {
        $guard = $this->guardName();

        return $request->user($guard) ?? $this->fallbackUser($request, $guard);
    }

    private function fallbackUser(Request $request, ?string $guard): mixed
    {
        return $guard !== null ? $request->user() : null;
    }

    private function guardName(): ?string
    {
        $name = $this->config->get('fortify.guard');

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * @param  Closure(Request): Response  $next
     */
    private function runRelaxed(Request $request, Closure $next): Response
    {
        $previous = [
            'identity.require_second_factor' => $this->config->get('identity.require_second_factor'),
            'identity.require_verified_email' => $this->config->get('identity.require_verified_email'),
        ];

        $this->stampSession($request);
        $this->config->set([
            'identity.require_second_factor' => false,
            'identity.require_verified_email' => false,
        ]);

        try {
            return $next($request);
        } finally {
            $this->config->set($previous);
        }
    }

    private function stampSession(Request $request): void
    {
        if ($this->canStampSession($request)) {
            $request->session()->put('auth.password_confirmed_at', Date::now()->unix());
        }
    }

    private function canStampSession(Request $request): bool
    {
        return $request->hasSession() && $this->resolveUser($request) !== null;
    }
}
