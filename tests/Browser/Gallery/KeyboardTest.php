<?php

/*
 * The keyboard patterns of the component gallery that have their own logic, in
 * a real browser (docs/diseno/accesibilidad.md#como-se-prueba): modal, tabs,
 * radio group and the menu bar panel.
 */

/**
 * A JavaScript expression that is true once the focused element has the given text.
 */
function focusedText(string $text): string
{
    return 'document.activeElement?.textContent.trim() === '.json_encode($text);
}

it('moves the focus into a modal, closes it with Escape and gives the focus back', function () {
    $page = gallery('light')->click('Abrir diálogo');

    $page->assertVisible('dialog[open]')
        ->assertScript('document.activeElement === document.querySelector("dialog[open] input")', true);

    $page->keys('dialog[open] input', 'Escape')
        ->assertNotPresent('dialog[open]')
        ->assertScript(focusedText('Abrir diálogo'), true);
});

it('starts a confirmation on Cancel, never on the action', function () {
    gallery('light')
        ->click('Eliminar shop')
        ->assertVisible('dialog[open]')
        ->assertScript(focusedText('Cancelar'), true);
});

it('moves between tabs with the arrow keys, Home and End', function () {
    $page = gallery('light');
    $selected = 'document.querySelector("[aria-label=\'Detalle del proyecto\'] [aria-selected=true]")?.textContent.trim()';

    $page->keys('[role=tab]:has-text("General")', 'ArrowRight')
        ->assertScript($selected, 'Compose')
        ->assertScript(focusedText('Compose'), true)
        ->assertSee('Panel de Compose.');

    $page->keys('[role=tab]:has-text("Compose")', 'End')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("Actividad")', true);

    $page->keys('[role=tab]:has-text("Actividad")', 'Home')
        ->assertScript($selected, 'General')
        ->assertSee('Panel general.');
});

it('chooses an option of a radio group with the arrow keys', function () {
    $page = gallery('light');
    $checked = 'document.querySelector("input[value=list]").checked';

    $page->assertScript($checked, false)
        ->keys('input[value=grid]', 'ArrowRight')
        ->assertScript($checked, true);
});

it('moves through the menu bar panel with the arrow keys', function () {
    $page = gallery('light');

    $page->keys('[data-test=menu-shop]', 'ArrowDown')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("blog")', true);

    // The failed row is disabled: ↓ skips it.
    $page->keys('[data-dock-menu-item]:focus', 'ArrowDown')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("Ajustes")', true);

    $page->keys('[data-dock-menu-item]:focus', 'Home')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("shop")', true);

    $page->keys('[data-dock-menu-item]:focus', 'ArrowRight')
        ->assertScript('document.activeElement?.getAttribute("aria-label")', 'Detener shop');

    $page->keys('[aria-label="Detener shop"]', 'ArrowLeft')
        ->assertScript('document.activeElement?.textContent.trim().startsWith("shop")', true);
});
