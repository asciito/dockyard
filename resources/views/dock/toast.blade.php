{{--
    The region where toasts appear (App\View\Toast): once per window, in its layout. It keeps
    across wire:navigate, so a toast sent with a redirect survives the new page. Its two live
    regions exist from the start, so screen readers announce each toast; danger ones
    interrupt. It is a manual popover, so toasts show above an open modal too, and a named
    region, so the toasts sit in a landmark. It carries the sentences that
    resources/js/dock/requests.js shows when a request fails.
--}}
@persist('dock-toast')
    <div
        {{ $attributes->class('fixed inset-auto end-4 bottom-4 m-0 overflow-visible border-0 bg-transparent p-0') }}
        popover="manual"
        role="region"
        aria-label="{{ __('Notifications') }}"
        x-data="dockToasts"
        x-on:mouseenter="pause()"
        x-on:mouseleave="resume()"
        x-on:focusin="pause()"
        x-on:focusout="resume($event)"
        data-dock-toasts
        data-dock-failed="{{ __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).') }}"
        data-dock-waiting="{{ __('Waiting for Dockyard to answer…') }}"
        data-dock-not-responding="{{ __('Dockyard is not responding. Wait a moment; if it does not come back, quit Dockyard and open it again.') }}"
        @if (config('app.debug')) data-dock-debug @endif
    >
        <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="announcements.polite"></div>
        <div class="sr-only" aria-live="assertive" aria-atomic="true" x-text="announcements.assertive"></div>

        <div class="flex w-80 flex-col gap-2">
            <template x-for="toast in toasts" :key="toast.id">
                <div
                    x-show="toast.visible"
                    x-transition:enter="transition duration-(--duration-base) ease-(--ease-standard) motion-reduce:transition-opacity"
                    x-transition:enter-start="translate-x-4 opacity-0 motion-reduce:translate-x-0"
                    x-transition:enter-end="translate-x-0 opacity-100"
                    x-transition:leave="transition-opacity duration-(--duration-fast) ease-(--ease-exit)"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="flex items-start gap-3 rounded-lg border border-subtle bg-surface-raised p-4 text-body text-ink shadow-md"
                >
                    @foreach (['success', 'warning', 'danger', 'info'] as $variant)
                        @php($tone = \App\View\Components\Dock\Tone::from($variant))
                        <dock:icon
                            :name="$tone->iconName()"
                            variant="mini"
                            :class="$tone->iconClass()"
                            x-show="toast.variant === '{{ $variant }}'"
                        />
                    @endforeach
                    <div class="min-w-0 flex-1 space-y-0.5">
                        <p class="text-heading" x-show="toast.heading" x-text="toast.heading"></p>
                        <p class="break-words" x-text="toast.text"></p>
                    </div>
                    <dock:button
                        variant="ghost"
                        size="xs"
                        square
                        icon="x-mark"
                        :label="__('Close notification')"
                        class="-me-1 -mt-0.5"
                        x-on:click="dismiss(toast.id)"
                    />
                </div>
            </template>
        </div>
    </div>
@endpersist
