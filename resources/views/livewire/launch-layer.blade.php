{{-- The launch layer (docs/diseno/patrones.md#arranque). Nothing shows while it does not cover the window. --}}
<div>
    @include('livewire.partials.poll', ['pollKey' => 'launch-layer'])

    <dock:modal
        wire:model="shown"
        variant="cover"
        aria-labelledby="launch-layer-title"
        x-on:close="document.querySelector('main h1')?.focus()"
    >
        {{-- Empty while hidden: the dialog stays, so showModal() can open it when the launch needs it. --}}
        @if ($shown)
            <div class="flex flex-col items-center gap-3">
                @if ($failed)
                    <dock:icon name="exclamation-triangle" variant="outline" class="text-danger" />
                @else
                    <dock:icon name="loading" variant="outline" class="text-accent" />
                @endif

                <dock:heading :level="2" size="title" id="launch-layer-title">
                    {{ $failed ? __('Could not start Docker') : __('Starting Dockyard') }}
                </dock:heading>

                {{-- The step is announced as it changes: the region exists while the layer shows. --}}
                <div role="status" aria-live="polite" class="w-full">
                    @unless ($failed)
                        <dock:text>{{ $step }}</dock:text>
                    @endunless
                </div>

                @if ($failed)
                    <dock:callout
                        variant="danger"
                        live="assertive"
                        class="w-full text-start"
                        >{{ $failure }}</dock:callout
                    >
                @endif

                <div class="flex flex-wrap items-center justify-center gap-2 pt-3">
                    <dock:button variant="ghost" wire:click="continueWithoutDocker" autofocus>
                        {{ __('Continue without Docker') }}
                    </dock:button>
                    <dock:button
                        aria-controls="launch-layer-log"
                        :aria-expanded="$showingLog ? 'true' : 'false'"
                        wire:click="$toggle('showingLog')"
                    >
                        {{ __('View log') }}
                    </dock:button>
                    @if ($failed)
                        <dock:button
                            variant="primary"
                            icon="arrow-path"
                            wire:click="retry"
                            >{{ __('Retry') }}</dock:button
                        >
                    @endif
                </div>

                <div id="launch-layer-log" class="w-full text-start" @if (! $showingLog) hidden @endif>
                    @if ($log !== null)
                        <dock:code :code="$log" language="log" max-height="sm" scroll-to-end />
                    @endif
                </div>
            </div>
        @endif
    </dock:modal>
</div>
