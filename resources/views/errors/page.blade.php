{{--
    Dockyard's error screen (docs/diseno/patrones.md#pantalla-de-error): the
    window without its sections and one empty state. Static on purpose, with
    plain links: Livewire may be what failed. It never shows the error.
--}}
<dock:app-shell :title="$title">
    <div class="mx-auto max-w-xl">
        <dock:empty-state :icon="$icon" :level="1" :title="$title" :description="$description">
            @if ($home ?? false)
                <dock:button
                    variant="primary"
                    :href="route('projects.index')"
                    >{{ __('Back to Projects') }}</dock:button
                >
            @endif

            @if ($retry ?? false)
                <dock:button :href="request()->fullUrl()">{{ __('Retry') }}</dock:button>
            @endif
        </dock:empty-state>
    </div>
</dock:app-shell>
