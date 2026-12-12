<dock:card>
    <dock:card.header :title="__('Preview')" :description="$previewDescription">
        <x-slot:actions>
            <dock:button
                size="sm"
                variant="ghost"
                square
                icon="camera"
                :label="__('Capture now')"
                wire:click="captureThumbnail"
                :disabled="$capturing"
            />
        </x-slot:actions>
    </dock:card.header>
    <dock:card.body>
        @if ($thumbnail)
            <dock:clickable-card
                flush
                wire:click="openSite({{ Js::from($project->slug) }})"
                :title="__('Open :url', ['url' => $url])"
            >
                <img
                    src="{{ route('thumbnails.show', ['slug' => $project->slug, 'v' => $thumbnail['updated_at']]) }}"
                    alt="{{ __('Screenshot of :name', ['name' => $project->name]) }}"
                    class="aspect-thumbnail w-full object-cover object-top transition-opacity duration-(--duration-fast) group-hover:opacity-90 motion-reduce:transition-none"
                />
                @if ($capturing)
                    <dock:badge icon="loading" class="absolute end-2 top-2 shadow-xs">{{ __('Updating') }}</dock:badge>
                @endif
            </dock:clickable-card>
        @elseif ($capturing)
            <div aria-busy="true">
                <dock:skeleton class="aspect-thumbnail w-full" />
            </div>
        @else
            <div class="grid aspect-thumbnail place-items-center rounded-lg border border-dashed border-subtle">
                <dock:text size="small">{{ __('No screenshot yet') }}</dock:text>
            </div>
        @endif

        @if ($captureError !== null)
            <dock:text size="small" tone="danger" class="mt-2 break-words">{{ $captureError }}</dock:text>
        @endif
    </dock:card.body>
</dock:card>
