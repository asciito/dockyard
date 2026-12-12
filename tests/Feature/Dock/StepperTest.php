<?php

/*
 * The stepper of the UI library: the progress of a flow in steps.
 */

use Dom\Element;
use Illuminate\View\ViewException;

beforeEach(function () {
    app()->setLocale('en');
});

/**
 * @param  list<array{key: string, label: string, state: string}>  $steps
 */
function renderStepper(array $steps, ?string $action = null): Element
{
    return renderDock('<dock:stepper :steps="$steps" :action="$action" />', ['steps' => $steps, 'action' => $action])->querySelector('nav');
}

/**
 * @return list<array{key: string, label: string, state: string}>
 */
function exampleSteps(): array
{
    return [
        ['key' => 'docker', 'label' => 'Docker', 'state' => 'completed'],
        ['key' => 'install', 'label' => 'Install', 'state' => 'skipped'],
        ['key' => 'resources', 'label' => 'Resources', 'state' => 'current'],
        ['key' => 'checks', 'label' => 'Checks', 'state' => 'pending'],
    ];
}

test('lists every step in order with its state in words, and marks the current one', function () {
    $stepper = renderStepper(exampleSteps());
    $list = $stepper->querySelectorAll('ol')->item(1);
    $items = iterator_to_array($list->querySelectorAll('li'));

    expect($stepper->getAttribute('aria-label'))->toBe('Progress')
        ->and(array_map(fn (Element $item) => preg_replace('/\s+/', ' ', trim($item->textContent)), $items))->toBe([
            'Docker Done',
            '2 Install Skipped',
            '3 Resources Current step',
            '4 Checks Pending',
        ])
        ->and($list->querySelector('[aria-current="step"]')->textContent)->toContain('Resources');
});

test('says where it is in one line and opens the whole list in a narrow window', function () {
    $stepper = renderStepper(exampleSteps());
    $toggle = $stepper->querySelector('button[aria-controls]');

    expect(preg_replace('/\s+/', ' ', $stepper->querySelector('p')->textContent))->toContain('Step 3 of 4 · Resources')
        ->and($toggle->textContent)->toContain('See all 4 steps')
        ->and($stepper->querySelector('#'.$toggle->getAttribute('aria-controls'))?->tagName)->toBe('DIV')
        ->and($stepper->querySelector('ol')->getAttribute('aria-hidden'))->toBe('true');
});

test('with an action, only the steps done or skipped go back to themselves', function () {
    $buttons = iterator_to_array(renderStepper(exampleSteps(), 'revisit')->querySelectorAll('li button'));

    expect(array_map(fn (Element $button) => $button->getAttribute('wire:click'), $buttons))
        ->toBe(["revisit('docker')", "revisit('install')"]);
});

test('without an action no step is a button', function () {
    expect(renderStepper(exampleSteps())->querySelectorAll('li button')->length)->toBe(0);
});

test('with every step done it says everything is ready', function () {
    $stepper = renderStepper([['key' => 'docker', 'label' => 'Docker', 'state' => 'completed']]);

    expect($stepper->textContent)->toContain('Everything is ready')
        ->and($stepper->querySelector('[aria-current]'))->toBeNull();
});

test('an unknown state is refused', function () {
    renderStepper([['key' => 'docker', 'label' => 'Docker', 'state' => 'done']]);
})->throws(ViewException::class, 'Unknown step state [done]');
