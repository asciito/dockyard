<div class="mx-auto max-w-4xl space-y-6">
    <dock:page-header :title="__('Settings')">
        <x-slot:description>
            {{ __('Router, certificates, DNS and how the app behaves.') }}
        </x-slot:description>
    </dock:page-header>

    <livewire:settings.environment />

    <livewire:settings.container-runtime />

    <div id="preferences" class="scroll-mt-6"><livewire:settings.preferences /></div>

    {{-- Appearance: stored per device, shared by both windows (App\View\Appearance) --}}
    <dock:card>
        <dock:card.header :title="__('Appearance')" :description="__('By default it follows the mode of the system.')">
            <x-slot:actions>
                <dock:radio.group
                    :label="__('Appearance')"
                    variant="segmented"
                    size="sm"
                    x-model="$store.appearance.mode"
                >
                    <dock:radio value="light" icon="sun" :label="__('Light')" />
                    <dock:radio value="dark" icon="moon" :label="__('Dark')" />
                    <dock:radio value="system" icon="computer-desktop" :label="__('System')" />
                </dock:radio.group>
            </x-slot:actions>
        </dock:card.header>
    </dock:card>

    <livewire:settings.language />

    <livewire:settings.maintenance />

    <div id="leftover-volumes" class="scroll-mt-6"><livewire:settings.leftover-volumes /></div>
</div>
