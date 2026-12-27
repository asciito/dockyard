<?php

/*
 * The shell of the window in a real browser, on the component gallery: the
 * sidebar folds, opens as a drawer below lg and keeps its floating button in
 * view.
 */

/**
 * A JavaScript expression with the distance from the top of the window of the first element that matches the selector.
 */
function topOf(string $selector): string
{
    return 'Math.round(document.querySelector('.json_encode($selector).').getBoundingClientRect().top)';
}

it('keeps the floating button of the sidebar in view while the page scrolls', function (int $width, string $button) {
    $page = gallery('light')->resize($width, 640);

    $page->script('window.scrollTo({ top: 2000, behavior: "instant" })');

    $page->assertScript('window.scrollY > 0', true)
        ->assertVisible($button)
        ->assertScript(topOf($button), 16);
})->with([
    'below lg' => [960, '[data-dock-sidebar-open-button]'],
    'from lg' => [1240, '[data-dock-sidebar-collapse]'],
]);

it('leaves room in the page header for the floating button below lg', function () {
    gallery('light')
        ->resize(960, 640)
        ->assertScript('document.querySelector("[data-dock-sidebar-open-button]").getBoundingClientRect().right < document.querySelector("[data-dock-page-title]").getBoundingClientRect().left', true);
});

// 480 px is the smallest window at 200 % zoom.
it('puts the actions of the page header under the title when they do not fit beside it', function () {
    $title = 'document.querySelector("[data-dock-page-title]")';
    $actions = 'document.querySelector("[data-dock-page-actions]")';

    gallery('light')
        ->resize(480, 640)
        ->assertScript("{$title}.scrollWidth <= {$title}.clientWidth", true)
        ->assertScript("{$actions}.getBoundingClientRect().top >= {$title}.getBoundingClientRect().bottom", true)
        ->assertScript("{$actions}.getBoundingClientRect().right <= document.documentElement.clientWidth", true)
        ->resize(960, 640)
        ->assertScript("{$actions}.getBoundingClientRect().top <= {$title}.getBoundingClientRect().top", true);
});

it('opens the sidebar drawer from its floating button and closes it from the one on its edge', function () {
    gallery('light')
        ->resize(960, 640)
        ->click('[data-dock-sidebar-open-button]')
        ->assertVisible('[data-dock-sidebar-close-button]')
        ->assertScript(eventually('document.activeElement?.closest("#dock-sidebar") !== null'), true)
        ->click('[data-dock-sidebar-close-button]')
        ->assertVisible('[data-dock-sidebar-open-button]')
        ->assertScript(eventually('document.activeElement?.hasAttribute("data-dock-sidebar-open-button") === true'), true);
});

it('folds the sidebar from its floating button and gives the focus to the one that unfolds it', function () {
    gallery('light')
        ->resize(1240, 800)
        ->click('[data-dock-sidebar-collapse]')
        ->assertVisible('[data-dock-sidebar-expand]')
        ->assertScript(eventually('document.activeElement?.hasAttribute("data-dock-sidebar-expand") === true'), true)
        ->click('[data-dock-sidebar-expand]')
        ->assertVisible('[data-dock-sidebar-collapse]');
});

it('keeps the page behind the open sidebar drawer still', function () {
    gallery('light')
        ->resize(960, 640)
        ->click('[data-dock-sidebar-open-button]')
        ->assertVisible('#dock-sidebar')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'hidden')
        ->keys('#dock-sidebar [aria-current="page"]', 'Escape')
        ->assertScript('getComputedStyle(document.documentElement).overflowY', 'visible');
});
