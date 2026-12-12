{{-- The component gallery (App\Livewire\Gallery): the main window's shell with a sidebar of its sections. --}}
<dock:app-shell :title="$title ?? null">
    <x-slot:sidebar>
        <dock:sidebar collapsible>
            <dock:sidebar.brand :href="route('gallery')" />
            <dock:sidebar.nav :label="__('Sections')">
                <dock:sidebar.item href="#texto" icon="document-text" current>{{ __('Text') }}</dock:sidebar.item>
                <dock:sidebar.item href="#acciones" icon="play">{{ __('Actions') }}</dock:sidebar.item>
                <dock:sidebar.item href="#formularios" icon="adjustments-horizontal">
                    {{ __('Forms') }}</dock:sidebar.item
                >
                <dock:sidebar.item href="#contenedores" icon="squares-2x2">{{ __('Containers') }}</dock:sidebar.item>
                <dock:sidebar.item href="#estado" icon="signal">{{ __('State and domain') }}</dock:sidebar.item>
                <dock:sidebar.item href="#datos" icon="table-cells">{{ __('Data and navigation') }}</dock:sidebar.item>
                <dock:sidebar.item href="#superposiciones" icon="information-circle">
                    {{ __('Overlays') }}</dock:sidebar.item
                >
                <dock:sidebar.item href="#barra-de-menus" icon="computer-desktop">
                    {{ __('Menu bar') }}</dock:sidebar.item
                >
                <dock:sidebar.item href="#errores" icon="exclamation-triangle">{{ __('Errors') }}</dock:sidebar.item>
            </dock:sidebar.nav>
            <dock:sidebar.spacer />
            <dock:radio.group :label="__('Appearance')" variant="segmented" size="sm" x-model="$store.appearance.mode">
                <dock:radio value="light" icon="sun" :label="__('Light')" />
                <dock:radio value="dark" icon="moon" :label="__('Dark')" />
                <dock:radio value="system" icon="computer-desktop" :label="__('System')" />
            </dock:radio.group>
        </dock:sidebar>
    </x-slot:sidebar>

    {{ $slot }}
</dock:app-shell>
