{{-- The confirmation before installing what is missing (ManagesSetup), with the plan: $plan --}}
<dock:modal wire:model="confirmingInstall" :title="__('Install what is missing?')">
    <div class="flex flex-col gap-3">
        <dock:text tone="ink">{{ __('Dockyard will do this, in this order:') }}</dock:text>
        <ol class="flex list-decimal flex-col gap-1 ps-5 text-body text-ink">
            @foreach ($plan as $planned)
                <li>{{ $planned }}</li>
            @endforeach
        </ol>
        <dock:text>{{ __('The password, if needed, is asked for by macOS, not by Dockyard.') }}</dock:text>
    </div>

    <x-slot:footer>
        <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
        <dock:button variant="primary" wire:click="installMissing">{{ __('Install') }}</dock:button>
    </x-slot:footer>
</dock:modal>
