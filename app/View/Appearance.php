<?php

namespace App\View;

use Illuminate\Support\HtmlString;

/**
 * The light, dark or system appearance of the windows
 * (docs/diseno/fundamentos.md#color).
 *
 * The choice is stored per device in the browser's local storage, which all
 * the app's windows share: the main window and the menu bar panel follow each
 * other through the `storage` event, and both follow the system while the
 * choice is `system`. The script goes inline in the <head> of every page
 * (`@dockAppearance`), so the `.dark` class is set before the first paint.
 *
 * Views change it through the Alpine store, for example
 * `<dock:radio.group variant="segmented" x-model="$store.appearance.mode">`.
 */
final class Appearance
{
    public const STORAGE_KEY = 'dockyard.appearance';

    public const MODES = ['light', 'dark', 'system'];

    /**
     * Runs once per window: a page loaded with wire:navigate only applies the
     * stored choice again, because the listeners are already there.
     */
    private const SCRIPT = <<<'JS'
        (() => {
            if (window.dockAppearance) {
                window.dockAppearance.apply();

                return;
            }

            const key = __KEY__;
            const modes = __MODES__;
            const system = window.matchMedia('(prefers-color-scheme: dark)');

            const read = () => {
                const mode = window.localStorage.getItem(key);

                return modes.includes(mode) ? mode : 'system';
            };

            const apply = (mode = read()) => {
                const dark = mode === 'dark' || (mode === 'system' && system.matches);

                document.documentElement.classList.toggle('dark', dark);
                document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
            };

            const write = (mode) => {
                if (mode === 'system' || !modes.includes(mode)) {
                    window.localStorage.removeItem(key);
                } else {
                    window.localStorage.setItem(key, mode);
                }

                apply(read());
            };

            window.dockAppearance = { read, apply, write };
            apply();

            system.addEventListener('change', () => apply());
            document.addEventListener('livewire:navigated', () => apply());

            // Another window changed it (a `null` key means the storage was cleared).
            window.addEventListener('storage', (event) => {
                if (event.key !== key && event.key !== null) {
                    return;
                }

                apply();

                if (window.Alpine) {
                    window.Alpine.store('appearance').mode = read();
                }
            });

            document.addEventListener('alpine:init', () => {
                window.Alpine.store('appearance', {
                    mode: read(),

                    init() {
                        window.Alpine.effect(() => write(this.mode));
                    },
                });
            });
        })();
        JS;

    /**
     * The inline <script> for the <head> of a page.
     */
    public static function script(): HtmlString
    {
        $script = strtr(self::SCRIPT, [
            '__KEY__' => json_encode(self::STORAGE_KEY),
            '__MODES__' => json_encode(self::MODES),
        ]);

        return new HtmlString('<script>'.$script.'</script>');
    }
}
