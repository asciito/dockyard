<?php

use App\View\Highlighting\CodeHighlighter;
use App\View\PathMask;

test('caddyfiles are highlighted on this machine with the nginx grammar and numbered lines', function () {
    $result = app(CodeHighlighter::class)->highlight("# Path: ~/Code/shop\nreverse_proxy shop:80\n", 'caddyfile');

    expect($result['numbered'])->toBeTrue()
        ->and($result['html'])->toContain('<span class="token" style="color: var(--color-accent-ink);">reverse_proxy</span>')
        ->and(substr_count($result['html'], 'class="line-number"'))->toBe(2);
});

test('yaml strings are green', function () {
    $html = app(CodeHighlighter::class)->highlight('image: caddy', 'yaml')['html'];

    expect($html)->toContain('style="color: var(--color-success-ink);">addy</span>');
});

test('highlighted code stays escaped', function (string $language) {
    $html = app(CodeHighlighter::class)->highlight("command: echo '<script>alert(1)</script>'", $language)['html'];

    expect($html)->not->toContain('<script>')->toContain('&lt;script&gt;');
})->with(['yaml', 'shell', 'dotenv', 'log']);

test('plain text is escaped and not numbered', function () {
    $result = app(CodeHighlighter::class)->highlight('<b>texto</b>', null);

    expect($result)->toBe(['html' => '&lt;b&gt;texto&lt;/b&gt;', 'numbered' => false]);
});

test('env files colour keys, values and comments with design tokens', function () {
    $html = app(CodeHighlighter::class)->highlight("# Base\nDB_PASSWORD=secret", 'dotenv')['html'];

    expect($html)->toBe(
        '<span style="color: var(--color-muted)"># Base</span>'."\n"
        .'<span style="color: var(--color-accent-ink)">DB_PASSWORD</span><span style="color: var(--color-muted)">=</span><span style="color: var(--color-success-ink)">secret</span>'
    );
});

test('logs are highlighted with design tokens and stay escaped', function () {
    $html = app(CodeHighlighter::class)->highlight("[10:00:01] Iniciando\n Container shop-app-1 Started\nERROR <b>boom</b>", 'log')['html'];

    expect($html)->toContain('<span style="color: var(--color-muted)">[10:00:01]</span>')
        ->toContain('<span style="color: var(--color-success-ink); font-weight: 600">Started</span>')
        ->toContain('<span style="color: var(--color-danger-ink); font-weight: 600">ERROR</span> &lt;b&gt;boom&lt;/b&gt;');
});

afterEach(function () {
    PathMask::useHome(null);
});
