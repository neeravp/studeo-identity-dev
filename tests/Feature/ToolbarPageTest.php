<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\ToolbarPage;

it('puts the toolbar before the closing body tag', function () {
    expect(ToolbarPage::insert('<html><body><p>x</p></body></html>', '<T>'))->toBe('<html><body><p>x</p><T></body></html>');
});

it('puts the toolbar before the last closing body tag, not one inside a script', function () {
    $html = '<html><body><script>var s = "</body>";</script><p>x</p></body></html>';

    expect(ToolbarPage::insert($html, '<T>'))->toBe('<html><body><script>var s = "</body>";</script><p>x</p><T></body></html>');
});

it('finds the closing body tag in any case', function () {
    expect(ToolbarPage::insert('<BODY>x</BODY>', '<T>'))->toBe('<BODY>x<T></BODY>');
});

it('adds nothing to a page without a closing body tag', function (string $html) {
    expect(ToolbarPage::insert($html, '<T>'))->toBeNull();
})->with(['a fragment' => ['<h1>x</h1>'], 'an empty page' => [''], 'an opening tag only' => ['<html><body>x']]);

it('adds nothing to a page that already holds the toolbar', function (string $element) {
    expect(ToolbarPage::insert("<html><body>{$element}</body></html>", '<T>'))->toBeNull();
})->with(['the element' => ['<identity-dev-toolbar data-users="/u"></identity-dev-toolbar>'], 'the element in capitals' => ['<IDENTITY-DEV-TOOLBAR></IDENTITY-DEV-TOOLBAR>']]);

it('is not fooled by the name of the element shown as text, as the page of an exception shows source code', function () {
    $page = '<html><body><pre>&lt;identity-dev-toolbar data-users="/u"&gt;</pre></body></html>';

    expect(ToolbarPage::insert($page, '<T>'))->toContain('<T></body>');
});

it('builds the element with the three paths and the address of the signed-in user, escaped', function () {
    $element = ToolbarPage::element('/identity-dev/users', '/identity-dev/login', '/identity-dev/logout', 'a"b<c>@x.test');

    expect($element)->toBe('<identity-dev-toolbar data-users="/identity-dev/users" data-login="/identity-dev/login" data-logout="/identity-dev/logout" data-user="a&quot;b&lt;c&gt;@x.test"></identity-dev-toolbar>');
});

it('builds the element for a guest with an empty user', function () {
    expect(ToolbarPage::element('/u', '/l', '/o', null))->toContain('data-user=""');
});

it('wraps the source in a script that Livewire runs once and that carries the nonce when there is one', function (?string $nonce, string $opening) {
    expect(ToolbarPage::script('run();', $nonce))->toBe($opening.'run();</script>');
})->with([
    'no nonce' => [null, '<script data-navigate-once>'],
    'a nonce' => ['abc123', '<script data-navigate-once nonce="abc123">'],
    'a nonce with a character to escape' => ['a"b', '<script data-navigate-once nonce="a&quot;b">'],
]);

it('does not let the source close the script early', function () {
    expect(ToolbarPage::script('var a = "</script>";', null))->toBe('<script data-navigate-once>var a = "<\/script>";</script>');
});

it('reads the nonce of the script directive of a policy', function (?string $policy, ?string $nonce) {
    expect(ToolbarPage::nonceFromPolicy($policy))->toBe($nonce);
})->with([
    'no policy' => [null, null],
    'an empty policy' => ['', null],
    'a script nonce' => ["default-src 'self'; script-src 'nonce-AbC+/=_-1' 'strict-dynamic'; style-src 'self'", 'AbC+/=_-1'],
    'the element directive wins' => ["script-src 'nonce-aaa'; script-src-elem 'nonce-bbb'", 'bbb'],
    'the default directive when no script directive' => ["default-src 'nonce-ddd'", 'ddd'],
    'a nonce of styles only' => ["script-src 'self'; style-src 'nonce-sss'", null],
    'the script directive wins over the default' => ["default-src 'nonce-ddd'; script-src 'nonce-ppp'", 'ppp'],
    'a second policy that holds one' => ["default-src 'self', script-src 'nonce-two'", 'two'],
    'a directive name in capitals' => ["SCRIPT-SRC 'nonce-up'", 'up'],
    'a nonce with a quote in it is not one' => ["script-src 'nonce-a\"b'", null],
]);

it('escapes the paths of the element', function () {
    $element = ToolbarPage::element('/u"x', '/l<y', '/o&z', null);

    expect($element)->toContain('data-users="/u&quot;x"')->toContain('data-login="/l&lt;y"')->toContain('data-logout="/o&amp;z"');
});

it('takes the first directive of a name when a policy repeats it, as a browser does', function () {
    expect(ToolbarPage::nonceFromPolicy("script-src 'nonce-first'; script-src 'nonce-second'"))->toBe('first');
});

it('builds the element with optional escaped preview label and lock path and omits them when null', function () {
    $local = ToolbarPage::element('/identity-dev/users', '/identity-dev/login', '/identity-dev/logout', null);
    $preview = ToolbarPage::element('/identity-dev/users', '/identity-dev/login', '/identity-dev/logout', 'owner@identity-dev.test', 'Pre"view', '/identity-dev/lock?x=1&y=2');

    expect($local)->not->toContain('data-label=')
        ->and($local)->not->toContain('data-lock=')
        ->and($preview)->toContain('data-label="Pre&quot;view"')
        ->and($preview)->toContain('data-lock="/identity-dev/lock?x=1&amp;y=2"');
});
