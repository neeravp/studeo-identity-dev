<?php

declare(strict_types=1);

namespace Studeo\IdentityDev\Support;

/**
 * Builds the standalone CSP-nonced HTML and strict Content Security Policy header for the client preview unlock screen.
 */
final class PreviewUnlockPage
{
    public static function html(string $actionPath, string $csrfToken, string $nonce, ?string $error = null): string
    {
        $escapedAction = self::escape($actionPath);
        $escapedToken = self::escape($csrfToken);
        $escapedNonce = self::escape($nonce);
        $errorBlock = $error === null ? '' : '<p class="error" role="alert">'.self::escape($error).'</p>';

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Client preview</title>
<style nonce="{$escapedNonce}">
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #101218; color: #eef1f7; font: 15px/1.5 system-ui, sans-serif; }
main { width: 100%; max-width: 420px; padding: 24px; border: 1px solid #2d3342; border-radius: 12px; background: #171a22; box-sizing: border-box; }
h1 { margin: 0 0 8px; font-size: 18px; }
p { margin: 0 0 16px; color: #b5bece; }
.error { padding: 10px 12px; border: 1px solid #8c3838; border-radius: 8px; background: #2c1618; color: #ffc8c4; }
label { display: block; margin-bottom: 6px; font-size: 13px; color: #cdd4e2; }
input[type="text"] { width: 100%; box-sizing: border-box; padding: 10px 12px; margin-bottom: 14px; border: 1px solid #3a4154; border-radius: 8px; background: #0c0e13; color: #eef1f7; font: inherit; }
button { width: 100%; padding: 10px 14px; border: 1px solid #5972a6; border-radius: 8px; background: #253659; color: #eef1f7; font: inherit; font-weight: 600; cursor: pointer; }
</style>
</head>
<body>
<main>
<h1>Client preview</h1>
<p>Paste a preview grant token or open a signed preview link to enable the preview toolbar.</p>
{$errorBlock}
<form id="preview-unlock-form" method="post" action="{$escapedAction}">
<input type="hidden" name="_token" value="{$escapedToken}">
<label for="preview-grant">Preview grant</label>
<input id="preview-grant" name="grant" type="text" autocomplete="off" spellcheck="false" required>
<button type="submit">Unlock preview</button>
</form>
</main>
<script nonce="{$escapedNonce}">
(() => {
  const hash = window.location.hash;
  if (!hash || hash.length < 2) return;
  const params = new URLSearchParams(hash.slice(1));
  const grant = params.get('grant');
  if (!grant) return;
  window.history.replaceState(null, '', window.location.pathname + window.location.search);
  const input = document.getElementById('preview-grant');
  const form = document.getElementById('preview-unlock-form');
  if (input && form) {
    input.value = grant;
    form.submit();
  }
})();
</script>
</body>
</html>
HTML;
    }

    public static function contentSecurityPolicy(string $nonce): string
    {
        return "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'nonce-{$nonce}'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
