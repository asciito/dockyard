{{-- The router at the foot of the sidebar (docs/diseno/patrones.md#ventana-principal). Folded, only the dot is left. --}}
{{-- The interval only depends on whether this is the app, so it never changes. --}}
<div wire:poll.{{ $poll }}="refreshState">
    <div
        class="flex items-center gap-3 rounded-lg border border-subtle bg-surface-raised p-2.5 shadow-xs lg:sidebar-collapsed:hidden"
    >
        <dock:state-dot :state="$state" size="lg" ping />
        <div class="min-w-0 flex-1">
            <p class="text-heading text-ink">{{ __('Router') }}</p>
            <dock:text size="small" class="truncate">{{ $detail }}</dock:text>
        </div>
        @if ($toggle)
            <dock:button
                size="sm"
                variant="ghost"
                square
                :icon="$toggle['icon']"
                :label="$toggle['label']"
                :loading="$toggle['loading']"
                :disabled="$toggle['disabled']"
                wire:click="toggle"
            />
        @endif
    </div>

    <div class="hidden place-items-center py-2 lg:sidebar-collapsed:grid">
        <dock:tooltip :content="__('Router: :detail', ['detail' => $detail])" position="right">
            <dock:state-dot :state="$state" size="lg" :label="__('Router: :detail', ['detail' => $detail])" />
        </dock:tooltip>
    </div>
</div>
