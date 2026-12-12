<div>
    {{-- Confirm opening the database client (inside the app a native question dialog is used instead). --}}
    <dock:confirm-modal
        wire:model="confirming"
        variant="default"
        :title="$title"
        :description="$description"
        :confirm="__('Open')"
        action="open"
    />

    {{-- The client is missing (inside the app a native error dialog is used instead). --}}
    <dock:modal
        wire:model="missing"
        role="alertdialog"
        :title="__(':client was not found', ['client' => $clientName])"
        :description="__(
            'Dockyard opens the connection of the add-on in :client. Download it from its official site, or choose another client in Settings.',
            ['client' => $clientName],
        )"
    >
        <x-slot:footer>
            <dock:button variant="ghost" autofocus x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="primary" icon="arrow-down-tray" wire:click="download" x-on:click="close()">
                {{ __('Download :client', ['client' => $clientName]) }}
            </dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
