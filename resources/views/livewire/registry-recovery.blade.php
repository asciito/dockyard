<div class="mx-auto max-w-xl">
    <dock:empty-state
        icon="circle-stack"
        :level="1"
        :title="__('The Dockyard database cannot be read')"
        :description="__('Your projects and add-ons are in :path and that file is damaged or is not a database.', ['path' => $database])"
    >
        <dock:button wire:click="$set('confirmingStartOver', true)">{{ __('Start over…') }}</dock:button>
        <dock:button variant="primary" wire:click="restore">{{ __('Restore a copy…') }}</dock:button>
    </dock:empty-state>

    @if ($problem !== null)
        <dock:callout variant="danger" :heading="__('What SQLite says')">
            {{-- prettier-ignore --}}
            <div class="selectable whitespace-pre-line">{{ $problem }}</div>
        </dock:callout>
    @endif

    <dock:text class="mt-4">
        {{ __('In both cases, the damaged database is kept next to the original with the date in its name. Your folders, their containers and the volumes are not touched.') }}
    </dock:text>

    <dock:confirm-modal
        wire:model="confirmingStartOver"
        :title="__('Start with an empty registry?')"
        :description="__(
            'Dockyard forgets your projects and add-ons. The damaged database is kept next to the original; your folders, their containers and the volumes are not touched, but the containers still running are left out of Stop all.',
        )"
        :confirm="__('Start over')"
        action="startOver"
    />
</div>
