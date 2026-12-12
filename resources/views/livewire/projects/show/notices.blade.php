@if ($failed || $warned || $composeErrors !== [])
    <div class="space-y-4">
        @if ($failed)
            <dock:operation-failure :message="$operation->failure()">
                <x-slot:actions>
                    <dock:button size="sm" wire:click="$set('tab', 'activity')">{{ __('View log') }}</dock:button>
                </x-slot:actions>
            </dock:operation-failure>
        @endif

        @if ($warned)
            <dock:operation-failure variant="warning" :message="$operation->warning()">
                <x-slot:actions>
                    <dock:button size="sm" wire:click="$set('tab', 'activity')">{{ __('View log') }}</dock:button>
                    @if ($caNeedsTrust)
                        <dock:button
                            size="sm"
                            :href="route('settings')"
                            wire:navigate
                            >{{ __('Open Settings') }}</dock:button
                        >
                    @endif
                </x-slot:actions>
            </dock:operation-failure>
        @endif

        @if ($composeErrors !== [])
            <dock:callout variant="warning" :heading="__('There is a problem with the compose file')">
                @foreach ($composeErrors as $error)
                    <p>{{ $error->localized() }}</p>
                @endforeach
                <x-slot:actions>
                    <dock:button size="sm" wire:click="$set('tab', 'compose')">{{ __('View details') }}</dock:button>
                </x-slot:actions>
            </dock:callout>
        @endif
    </div>
@endif
