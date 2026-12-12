<dock:app-shell :title="$title ?? null">
    <x-slot:sidebar>
        <dock:sidebar collapsible>
            <dock:sidebar.brand :href="route('projects.index')" wire:navigate />
            <dock:sidebar.nav :label="__('Sections')">
                <dock:sidebar.item
                    :href="route('projects.index')"
                    icon="squares-2x2"
                    :current="request()->routeIs('projects.*')"
                    wire:navigate
                >
                    {{ __('Projects') }}
                </dock:sidebar.item>
                <dock:sidebar.item
                    :href="route('addons.index')"
                    icon="circle-stack"
                    :current="request()->routeIs('addons.*')"
                    wire:navigate
                >
                    {{ __('Add-ons') }}
                </dock:sidebar.item>
                <dock:sidebar.item
                    :href="route('settings')"
                    icon="cog-6-tooth"
                    :current="request()->routeIs('settings')"
                    wire:navigate
                >
                    {{ __('Settings') }}
                </dock:sidebar.item>
            </dock:sidebar.nav>
            <dock:sidebar.spacer />
            <livewire:router-status />
        </dock:sidebar>
    </x-slot:sidebar>

    {{ $slot }}

    {{-- The toasts of the operations launched from this window, kept across wire:navigate. --}}
    @persist('operation-outcomes')
        <livewire:operation-outcomes />
    @endpersist

    {{-- The launch layer covers the window while the launch gets Docker ready; «Continue without Docker» holds across wire:navigate. --}}
    @persist('launch-layer')
        <livewire:launch-layer />
    @endpersist
</dock:app-shell>
