<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * The text of a page and of the toolbar's own markup: where the toolbar goes, what it is made of, and which nonce its script may carry. Nothing here
 * knows a request or a response; the middleware decides which responses are pages.
 */
final class ToolbarPage
{
    private const string TAG = '<identity-dev-toolbar';

    private const array SCRIPT_DIRECTIVES = ['script-src-elem', 'script-src', 'default-src'];

    /**
     * The page with the markup before its last closing body tag, or null when the page has no closing body tag or already holds the toolbar.
     */
    public static function insert(string $html, string $markup): ?string
    {
        $at = strripos($html, '</body>');

        if ($at === false || stripos($html, self::TAG) !== false) {
            return null;
        }

        return substr($html, 0, $at).$markup.substr($html, $at);
    }

    /**
     * The element, with the paths of its routes (it knows no prefix), the address of the signed-in user if any, and optional preview label and lock path.
     */
    public static function element(
        string $usersPath,
        string $loginPath,
        string $logoutPath,
        ?string $userEmail,
        ?string $label = null,
        ?string $lockPath = null,
    ): string {
        $attributes = [
            sprintf('data-users="%s"', self::escape($usersPath)),
            sprintf('data-login="%s"', self::escape($loginPath)),
            sprintf('data-logout="%s"', self::escape($logoutPath)),
            sprintf('data-user="%s"', self::escape($userEmail ?? '')),
        ];

        if ($label !== null) {
            $attributes[] = sprintf('data-label="%s"', self::escape($label));
        }

        if ($lockPath !== null) {
            $attributes[] = sprintf('data-lock="%s"', self::escape($lockPath));
        }

        return self::TAG.' '.implode(' ', $attributes).'></identity-dev-toolbar>';
    }

    /**
     * The script tag. Livewire runs a body script again after each navigation unless it carries the attribute, and the script defines its element once
     * anyway; the attribute only saves the second run.
     */
    public static function script(string $source, ?string $nonce): string
    {
        $attribute = $nonce === null ? '' : ' nonce="'.self::escape($nonce).'"';

        return '<script data-navigate-once'.$attribute.'>'.str_ireplace('</script', '<\/script', $source).'</script>';
    }

    /**
     * The nonce that the policies of a header allow script elements to carry: from the directive that governs them, the first policy that has one.
     */
    public static function nonceFromPolicy(?string $header): ?string
    {
        foreach (explode(',', (string) $header) as $policy) {
            $nonce = self::nonceOfPolicy($policy);

            if ($nonce !== null) {
                return $nonce;
            }
        }

        return null;
    }

    private static function nonceOfPolicy(string $policy): ?string
    {
        $directives = self::directives($policy);

        foreach (self::SCRIPT_DIRECTIVES as $name) {
            if (isset($directives[$name])) {
                return self::nonceIn($directives[$name]);
            }
        }

        return null;
    }

    /**
     * @return array<string, string> the sources of each directive, by lower-case name
     */
    private static function directives(string $policy): array
    {
        $directives = [];

        foreach (explode(';', $policy) as $directive) {
            [$name, $sources] = array_pad(preg_split('/\s+/', trim($directive), 2) ?: [], 2, '');
            $directives[strtolower($name)] ??= $sources;
        }

        return $directives;
    }

    private static function nonceIn(string $sources): ?string
    {
        return preg_match("/'nonce-([A-Za-z0-9+\\/=_-]+)'/", $sources, $match) === 1 ? $match[1] : null;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
