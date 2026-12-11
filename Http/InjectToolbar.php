<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Vite;
use Studeo\IdentityDev\Support\ToolbarPage;
use Studeo\IdentityDev\Support\ToolbarScript;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the toolbar to a full page of the browser, before its last closing body tag: a GET that did not ask for JSON, answered with HTML (or with no content
 * type yet, which is how the page of an error leaves the framework) and a closing body tag. A redirect, a download, a stream, a file, an empty or JSON
 * answer, a request of Inertia or Livewire, and a page that already holds the toolbar are left as they are.
 */
final class InjectToolbar
{
    public function __construct(
        private readonly UrlGenerator $urls,
        private readonly ?PreviewRequest $preview = null,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldInject($request, $response)) {
            $this->addTo($response, $request);
        }

        return $response;
    }

    private function shouldInject(Request $request, Response $response): bool
    {
        return $this->allowsPreview($request) && $this->asksForAPage($request) && $this->isHtml($response);
    }

    private function allowsPreview(Request $request): bool
    {
        if ($this->preview === null) {
            return true;
        }

        if ($request->routeIs('identity-dev.preview.unlock.show')) {
            return false;
        }

        return $this->preview->hasValidGrant($request);
    }

    private function addTo(Response $response, Request $request): void
    {
        $page = ToolbarPage::insert((string) $response->getContent(), $this->markup($request, $response));

        if ($page === null) {
            return;
        }

        $response->setContent($page);
        $response->headers->remove('Content-Length');
    }

    private function markup(Request $request, Response $response): string
    {
        $script = new ToolbarScript(dirname(__DIR__).'/resources/toolbar.js');
        $nonce = Vite::cspNonce() ?? ToolbarPage::nonceFromPolicy($response->headers->get('Content-Security-Policy'));

        return $this->element($request).ToolbarPage::script($script->source(), $nonce);
    }

    private function element(Request $request): string
    {
        return ToolbarPage::element(
            $this->urls->route('identity-dev.users', [], false),
            $this->urls->route('identity-dev.login', [], false),
            $this->urls->route('identity-dev.logout', [], false),
            $this->addressOfTheUser($request),
            $this->preview === null ? null : 'Preview',
            $this->preview === null ? null : $this->urls->route('identity-dev.preview.lock', [], false),
        );
    }

    private function addressOfTheUser(Request $request): ?string
    {
        $guard = config('fortify.guard');
        $email = data_get($request->user(is_string($guard) && $guard !== '' ? $guard : null), 'email');

        return is_string($email) ? $email : null;
    }

    private function asksForAPage(Request $request): bool
    {
        return $request->isMethod('GET') && ! $request->expectsJson() && ! $request->headers->has('X-Inertia') && ! $request->headers->has('X-Livewire');
    }

    private function isHtml(Response $response): bool
    {
        return ! $this->hasNoPageToChange($response) && $this->hasHtmlType($response);
    }

    /**
     * A redirect and an empty answer have no page; a stream and a file have no content to read (`getContent()` gives false); JSON has its own type.
     */
    private function hasNoPageToChange(Response $response): bool
    {
        return $response->isRedirection() || $response->isEmpty() || $this->isAttachment($response);
    }

    private function isAttachment(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Disposition'), 'attachment');
    }

    private function hasHtmlType(Response $response): bool
    {
        $type = strtolower((string) $response->headers->get('Content-Type'));

        return $type === '' || str_starts_with($type, 'text/html');
    }
}
