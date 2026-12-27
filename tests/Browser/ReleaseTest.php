<?php

/*
 * What the overlays and the fields of the UI library leave behind in a real
 * browser: a closed tooltip listens to nothing outside its trigger, a toast
 * stack that goes away stops its timers, a confirmation follows its wire:model,
 * and a form whose request failed does not take the focus later.
 */

use App\Dockyard\Operations\OperationKey;
use App\View\Toast;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;

it('listens to the window only while a tooltip is open', function () {
    $page = visit(route('gallery'));

    $page->script(<<<'JS'
        (async () => {
            window.globalListeners = new Set();

            for (const target of [window, document]) {
                const add = target.addEventListener.bind(target);
                const remove = target.removeEventListener.bind(target);

                target.addEventListener = (type, handler, ...rest) => {
                    window.globalListeners.add(handler);

                    return add(type, handler, ...rest);
                };
                target.removeEventListener = (type, handler, ...rest) => {
                    window.globalListeners.delete(handler);

                    return remove(type, handler, ...rest);
                };
            }

            const trigger = document.createElement('button');
            trigger.id = 'probe-trigger';
            // Clear of the sidebar, which sits above what the page puts over it.
            trigger.style.cssText = 'position: fixed; top: 5rem; left: 20rem';
            trigger.innerHTML = 'Sonda<span popover="manual" data-position="bottom" x-data="dockTooltip" :style="placement">Pista</span>';
            document.body.append(trigger);

            await new Promise((resolve) => setTimeout(resolve, 50));
        })()
        JS);

    $page->assertScript('window.globalListeners.size', 0);

    $open = 'document.querySelector("#probe-trigger [popover]").matches(":popover-open")';

    $page->hover('#probe-trigger')
        ->assertScript(eventually($open), true)
        ->assertScript('window.globalListeners.size', 3);

    $page->hover('#formularios-titulo')
        ->assertScript(eventually("! {$open}"), true)
        ->assertScript('window.globalListeners.size', 0)
        ->assertNoJavaScriptErrors();
});

it('stops the timers of a toast stack that goes away', function () {
    $page = visit(route('gallery'));

    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'info', text: 'Se queda', key: 'stays' })");
    $page->script("Livewire.dispatch('".Toast::EVENT."', { variant: 'info', text: 'Se cierra', duration: 0 })");
    $page->assertSee('Se queda')->assertSee('Se cierra');

    $event = Toast::EVENT;

    // The short timer starts in the task that takes the stack away, so it cannot end before that.
    $page->script(<<<JS
        (() => {
            const stack = document.querySelector('[data-dock-toasts]');
            window.stack = Alpine.\$data(stack);
            Livewire.dispatch('{$event}', { variant: 'info', text: 'Se queda', key: 'stays', duration: 300 });
            window.stack.dismiss(window.stack.toasts[1].id);
            stack.remove();
        })()
        JS);

    $page->assertScript('window.stack.toasts[0].remaining', 300)
        ->wait(0.8)
        ->assertScript('window.stack.toasts.map((toast) => [toast.text, toast.visible])', [['Se queda', true], ['Se cierra', false]])
        ->assertNoJavaScriptErrors();
});

it('closes a confirmation once its action succeeds', function () {
    $page = visit(route('gallery'))->click('Eliminar shop');

    $page->assertVisible('dialog[open]')
        ->script('document.querySelector("dialog[open] [wire\\\\:click]").click()');

    $page->assertNotPresent('dialog[open]')->assertNoJavaScriptErrors();
});

it('does not focus a field later when the request of its form got no answer', function () {
    $focused = visit(route('gallery'))->script(<<<'JS'
        (async () => {
            const component = Livewire.first();
            const form = document.createElement('form');
            form.setAttribute('x-ignore', '');
            form.setAttribute('wire:submit', 'save');
            form.innerHTML = '<input id="probe-field" aria-invalid="true">';
            component.$el.append(form);

            const fetch = window.fetch;
            window.fetch = () => {
                window.fetch = fetch;

                return Promise.reject(new TypeError('Failed to fetch'));
            };

            form.dispatchEvent(new Event('submit', { cancelable: true }));
            await component.$refresh().catch(() => null);
            await component.fit(100);

            return document.activeElement?.id ?? null;
        })()
        JS);

    expect($focused)->not->toBe('probe-field');
});

it('focuses the first invalid field of a form sent with errors', function () {
    $focused = visit(route('gallery'))->script(<<<'JS'
        (async () => {
            const component = Livewire.first();
            const form = document.createElement('form');
            form.setAttribute('x-ignore', '');
            form.setAttribute('wire:submit', 'save');
            form.innerHTML = '<input id="probe-field" aria-invalid="true">';
            component.$el.append(form);

            form.dispatchEvent(new Event('submit', { cancelable: true }));
            await component.fit(100);

            return document.activeElement?.id ?? null;
        })()
        JS);

    expect($focused)->toBe('probe-field');
});

it('keeps open the confirmation that the call to its own method opens', function () {
    Http::fake();
    $this->fakeDocker(results: $this->operationLaunches());
    $path = $this->projectFolder('Blog Api', ['docker-compose.yml' => "services:\n  app:\n    image: php\n    ports: ['8080:80']\n"]);

    $page = visit(route('projects.index'))
        ->click('Agregar proyecto')
        ->type('[placeholder="/Users/tu/Code/mi-proyecto"]', $path)
        ->assertSee('Esta carpeta ya tiene compose')
        ->click('form[wire\\:submit="link"] [type="submit"]');

    $page->wait(0.5)
        ->assertVisible('dialog[open][role="alertdialog"]')
        ->click('dialog[open][role="alertdialog"] [wire\\:click]');

    $page->assertNotPresent('dialog[open]')->assertNoJavaScriptErrors();

    $this->assertOperationLaunched(OperationKey::project('blog-api'), ['dockyard:link', '--no-interaction', '--', $path]);
});

it('keeps a confirmation open when its action fails and the screen leaves it open', function () {
    Exceptions::fake();
    $this->registryDatabaseOnDisk();
    $this->unreadableRegistryDatabase();

    $page = visit(route('registry.recovery'))->click('Empezar de cero…');
    $page->assertVisible('dialog[open][role="alertdialog"]');

    chmod($this->home, 0555);

    try {
        $page->click('dialog[open][role="alertdialog"] [wire\\:click]')
            ->assertSee('No se pudo')
            ->wait(0.5)
            ->assertVisible('dialog[open][role="alertdialog"]')
            ->assertNoJavaScriptErrors();
    } finally {
        chmod($this->home, 0755);
    }
});
