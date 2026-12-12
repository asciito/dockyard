<?php

use App\Dockyard\Exceptions\DockyardException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;

/*
 * A request of the window that fails (an action, a poll, a lazy load) is
 * answered with what the window can tell, never with Laravel's error page.
 */

beforeEach(function () {
    config(['app.debug' => false]);
    Exceptions::fake();

    Route::middleware('web')->get('/failing/unexpected', fn () => throw new RuntimeException('SQLSTATE[HY000]: secret'));
    Route::middleware('web')->get('/failing/dockyard', fn () => throw DockyardException::commandFailed(':name could not be started', 'port is already allocated', ['name' => 'shop']));
    Route::middleware('web')->get('/failing/missing', fn () => abort(404));
});

test('a livewire request that fails unexpectedly gets a sentence of dockyard', function () {
    $this->withHeader('X-Livewire', '1')->get('/failing/unexpected')
        ->assertStatus(500)
        ->assertExactJson(['message' => __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).')]);

    Exceptions::assertReported(RuntimeException::class);
});

test('a failure of dockyard is told without what the command printed', function () {
    $this->withHeader('X-Livewire', '1')->get('/failing/dockyard')
        ->assertStatus(500)
        ->assertExactJson(['message' => 'No se pudo iniciar shop.']);
});

test('an http error keeps its status', function () {
    $this->withHeader('X-Livewire', '1')->get('/failing/missing')->assertNotFound();
});

test('while developing, the error page with its trace is kept', function () {
    config(['app.debug' => true]);

    $response = $this->withHeader('X-Livewire', '1')->get('/failing/unexpected')->assertStatus(500);

    expect($response->headers->get('Content-Type'))->not->toContain('json');
});

test('a page that fails shows dockyard\'s error screen, never the error', function () {
    $this->get('/failing/unexpected')
        ->assertStatus(500)
        ->assertSee(__('Dockyard could not show this page'))
        ->assertSee(__('Back to Projects'))
        ->assertSee(__('Retry'))
        ->assertDontSee('SQLSTATE')
        ->assertDontSee('wire:click', false);
});

test('a page that does not exist says so, in the language of the app', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('Esta página no existe')
        ->assertSee(route('projects.index'), false)
        ->assertDontSee(__('Retry'));
});

test('a page opened outside the app offers no way in', function () {
    Route::middleware('web')->get('/failing/forbidden', fn () => abort(403));

    $this->get('/failing/forbidden')
        ->assertForbidden()
        ->assertSee(__('Dockyard only opens from its app'))
        ->assertDontSee(__('Back to Projects'));
});
