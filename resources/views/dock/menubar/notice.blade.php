{{--
    A failure or a warning in the menu bar panel, in place of a toast (the panel is narrower
    than one): a row above the menu, one at a time, the newest replacing the last, until it is
    closed or the panel is. It takes the danger and warning toasts the panel sends
    (resources/js/dock/menubar-notice.js); success and info are left out. It carries the
    sentences of resources/js/dock/requests.js, as the toast region does in the main window.
--}}
<div
    x-data="dockMenubarNotice"
    role="alert"
    class="contents"
    data-dock-failed="{{ __('Dockyard ran into a problem and could not finish. Try again; if it keeps happening, the details are in its log (Settings › Maintenance).') }}"
    data-dock-waiting="{{ __('Waiting for Dockyard to answer…') }}"
    data-dock-not-responding="{{ __('Dockyard is not responding. Wait a moment; if it does not come back, quit Dockyard and open it again.') }}"
    @if (config('app.debug')) data-dock-debug @endif
>
    <template x-if="notice">
        <div
            class="flex items-start gap-2 rounded-menu p-2.5 text-small"
            :class="notice.variant === 'danger' ? '{{ \App\View\Components\Dock\Tone::Danger->softClasses() }}' : '{{ \App\View\Components\Dock\Tone::Warning->softClasses() }}'"
            data-dock-menubar-notice
        >
            @foreach (['danger', 'warning'] as $variant)
                <dock:icon
                    :name="\App\View\Components\Dock\Tone::from($variant)->iconName()"
                    variant="mini"
                    x-show="notice.variant === '{{ $variant }}'"
                />
            @endforeach
            <div class="min-w-0 flex-1 space-y-0.5 break-words select-text">
                <p class="font-medium" x-show="notice.heading" x-text="notice.heading"></p>
                <p x-text="notice.text"></p>
            </div>
            <dock:button
                variant="ghost"
                size="xs"
                square
                icon="x-mark"
                :label="__('Close notification')"
                class="-me-1 -mt-0.5"
                x-on:click="close()"
            />
        </div>
    </template>
</div>
