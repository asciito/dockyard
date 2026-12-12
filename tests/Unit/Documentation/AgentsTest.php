<?php

/*
 * `php artisan boost:update` replaces everything from the first opening tag
 * of its guidelines block to its closing tag, and appends the block when it
 * finds no whole one. AGENTS.md must therefore never spell those tags out in
 * its own text: an update would take that mention for the start of the block
 * and overwrite the rules that follow it.
 */

/** The expression Laravel Boost uses to find its block (GuidelineWriter). */
const BOOST_BLOCK = '/<laravel-boost-guidelines>.*?<\/laravel-boost-guidelines>/s';

it('names the tags of the Boost guidelines block only inside that block', function () {
    $rules = preg_replace(BOOST_BLOCK, '', (string) file_get_contents(dirname(__DIR__, 3).'/AGENTS.md'));

    expect($rules)
        ->not->toContain('<laravel-boost-guidelines>')
        ->not->toContain('</laravel-boost-guidelines>');
});

it('has Boost write the guidelines of Claude Code to CLAUDE.md, never to AGENTS.md', function () {
    $config = require dirname(__DIR__, 3).'/config/boost.php';

    expect($config['agents']['claude_code']['guidelines_path'] ?? null)->toBe('CLAUDE.md');
});
