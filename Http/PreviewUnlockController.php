<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ViewErrorBag;
use Studeo\IdentityDev\Exceptions\GuardCannotSignInException;
use Studeo\IdentityDev\Support\PreviewGate;
use Studeo\IdentityDev\Support\PreviewUnlockPage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves the standalone preview unlock page, validates signed preview link grants into an aligned HttpOnly cookie, and locks preview access on request.
 */
final readonly class PreviewUnlockController
{
    private const string INVALID_GRANT = 'The preview grant is invalid, expired, or for another host. Request a fresh preview link.';

    public function __construct(
        private PreviewGate $gate,
        private UrlGenerator $urls,
        private AuthManager $auth,
    ) {}

    public function show(Request $request): Response
    {
        $nonce = Vite::cspNonce() ?? base64_encode(random_bytes(16));
        $html = PreviewUnlockPage::html(
            $this->urls->route('identity-dev.preview.unlock.store', [], false),
            (string) csrf_token(),
            $nonce,
            $this->grantError($request),
        );

        $response = $this->withNoIndexHeaders(response($html, 200));
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', PreviewUnlockPage::contentSecurityPolicy($nonce));

        return $response;
    }

    public function store(Request $request): Response
    {
        $grant = $request->input('grant');
        $expiresAt = is_string($grant) ? $this->gate->verifyLinkGrant($grant) : null;

        if ($expiresAt === null) {
            return $this->refuseUnlock($request);
        }

        return $this->grantUnlock($request, $expiresAt);
    }

    public function lock(Request $request): Response
    {
        $this->sessionGuard()->logout();
        $this->resetSession($request);
        $response = $this->withNoIndexHeaders($this->lockedResponse($request));
        $response->headers->setCookie($this->gate->expireCookie($request->isSecure()));

        return $response;
    }

    private function grantError(Request $request): ?string
    {
        $errors = $request->session()->get('errors');

        if (! $errors instanceof ViewErrorBag) {
            return null;
        }

        $message = $errors->first('grant');

        return $message !== '' ? $message : null;
    }

    private function refuseUnlock(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->withNoIndexHeaders(response()->json([
                'message' => self::INVALID_GRANT,
                'errors' => ['grant' => [self::INVALID_GRANT]],
            ], 422));
        }

        return $this->withNoIndexHeaders(
            redirect()->route('identity-dev.preview.unlock.show')->withErrors(['grant' => self::INVALID_GRANT]),
        );
    }

    private function grantUnlock(Request $request, int $expiresAt): Response
    {
        $response = $this->withNoIndexHeaders(
            $request->expectsJson()
                ? response()->json(['unlocked' => true, 'expires_at' => $expiresAt])
                : redirect('/'),
        );
        $response->headers->setCookie($this->gate->makeCookie($expiresAt, $request->isSecure()));

        return $response;
    }

    private function resetSession(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function lockedResponse(Request $request): Response
    {
        return $request->expectsJson()
            ? response()->json(['locked' => true])
            : redirect('/');
    }

    private function withNoIndexHeaders(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function guard(): Guard
    {
        return $this->auth->guard($this->guardName());
    }

    private function sessionGuard(): StatefulGuard
    {
        $guard = $this->guard();

        return $guard instanceof StatefulGuard ? $guard : throw new GuardCannotSignInException((string) ($this->guardName() ?? config('auth.defaults.guard')));
    }

    private function guardName(): ?string
    {
        $name = config('fortify.guard');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
