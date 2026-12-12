{{-- Saved on change, like the appearance. Each language is named in itself, in its own language. --}}
<dock:card>
    <dock:card.header :title="__('Language')" :description="__('By default it follows the language of the system.')">
        <x-slot:actions>
            <dock:radio.group :label="__('Language')" variant="segmented" size="sm" wire:model.live="locale">
                <dock:radio value="es" label="Español" lang="es" />
                <dock:radio value="en" label="English" lang="en" />
                <dock:radio value="auto" icon="computer-desktop" :label="__('System')" />
            </dock:radio.group>
        </x-slot:actions>
    </dock:card.header>
</dock:card>
