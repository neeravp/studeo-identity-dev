<?php

declare(strict_types=1);

use Studeo\IdentityDev\Support\ToolbarScript;

function toolbarSource(): string
{
    return (new ToolbarScript(dirname(__DIR__, 2).'/resources/toolbar.js'))->source();
}

it('reads the source of the script from its file, once', function () {
    $script = new ToolbarScript(dirname(__DIR__, 2).'/resources/toolbar.js');

    expect($script->source())->toBe($script->source())->and($script->source())->toContain('identity-dev-toolbar');
});

it('refuses a file that is missing, naming it', function () {
    $script = new ToolbarScript('/nowhere/toolbar.js');

    expect(fn () => $script->source())->toThrow(RuntimeException::class, '/nowhere/toolbar.js');
});

it('loads nothing from outside: no address, no import, no worker, no frame', function (string $pattern) {
    expect(toolbarSource())->not->toMatch($pattern);
})->with([
    'a web address' => ['~https?:|//[a-z0-9-]+\.[a-z]{2,}~i'],
    'a CSS import' => ['~@import~i'],
    'an import of a module' => ['~\bimport\s*[({"\'`]|\bimport\s+\w+\s+from~'],
    'a dynamic loader' => ['~\bimportScripts\b|new\s+Worker|new\s+EventSource|new\s+WebSocket|sendBeacon~'],
    'a frame or an object' => ['~createElement\(\s*[\'"](iframe|object|embed|script|link)[\'"]~i'],
    'a url() in CSS' => ['~url\(~i'],
]);

it('builds nothing from text: no markup is parsed and nothing is evaluated', function (string $pattern) {
    expect(toolbarSource())->not->toMatch($pattern);
})->with([
    'innerHTML' => ['~innerHTML~'],
    'outerHTML' => ['~outerHTML~'],
    'insertAdjacentHTML' => ['~insertAdjacent~'],
    'document.write' => ['~document\.write~'],
    'eval' => ['~\beval\s*\(|new\s+Function|setTimeout\(\s*[\'"`]|setInterval\(\s*[\'"`]~'],
    'a range that parses markup' => ['~createContextualFragment|DOMParser|setHTMLUnsafe|parseHTMLUnsafe~'],
]);

it('needs no inline style, which a strict policy refuses: no style attribute and no style element', function (string $pattern) {
    expect(toolbarSource())->not->toMatch($pattern);
})->with([
    'a style attribute' => ['~setAttribute\(\s*[\'"]style[\'"]~'],
    'a style property on an element' => ['~\.style\b|\.cssText~'],
    'a style element' => ['~createElement\(\s*[\'"]style[\'"]~'],
]);

it('styles the shadow root with a constructed stylesheet', function () {
    expect(toolbarSource())->toContain('new CSSStyleSheet()')->toContain('adoptedStyleSheets')->toContain('attachShadow');
});

it('reads and writes the remembered state only inside a try block, because storage can be blocked', function () {
    $source = toolbarSource();

    expect(substr_count($source, 'localStorage'))->toBeGreaterThan(0)
        ->and(preg_match_all('~try\s*\{[^{}]*localStorage[^{}]*\}\s*catch~', $source))->toBe(substr_count($source, 'localStorage'));
});

it('defines the element once however often the script runs', function () {
    expect(toolbarSource())->toMatch('~if \(customElements\.get\(TAG\)\) return;~')
        ->toContain("const TAG = 'identity-dev-toolbar';")
        ->toContain('customElements.define(TAG, Toolbar)');
});

it('sends the token of the cookie the framework sets, never one baked into the page', function () {
    expect(toolbarSource())->toContain('XSRF-TOKEN')->toContain('X-XSRF-TOKEN');
});

it('docks at the bottom left by default and drags across all four corners in local storage', function () {
    $source = toolbarSource();

    expect($source)
        ->toContain('left: 12px; bottom: 12px;')
        ->toContain("const CORNER_KEY = 'identity-dev:toolbar:corner';")
        ->toContain("const CORNERS = ['bl', 'br', 'tl', 'tr'];")
        ->toContain('data-corner="br"')
        ->toContain('data-corner="tl"')
        ->toContain('data-corner="tr"')
        ->toContain(':not([data-dragging])')
        ->toContain(':host([data-dragging]) {')
        ->toContain('pointerdown')
        ->toContain('pointermove')
        ->toContain('pointerup');

    expect($source)->not->toContain('right: 12px; bottom: 12px;');
});

it('supports custom pill label, lock button when configured, and preview-aware refusal copy', function () {
    $source = toolbarSource();

    expect($source)
        ->toContain("this.dataset.label || 'Dev'")
        ->toContain('this.dataset.lock')
        ->toContain("node('button', 'lock', 'Lock')")
        ->toContain('this.post(this.dataset.lock)')
        ->toContain('Preview access has expired or is not active')
        ->toContain('Preview toolbar access was refused.');
});
