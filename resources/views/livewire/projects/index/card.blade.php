{{-- A registered project: its thumbnail, state and address, and its lifecycle actions. --}}
<dock:card wire:key="project-{{ $card['project']->slug }}" class="flex flex-col overflow-hidden">
    {{-- Repeats the name's link for the pointer, so it stays out of the Tab order (accesibilidad.md). --}}
    <a
        href="{{ $card['url'] }}"
        wire:navigate
        tabindex="-1"
        aria-hidden="true"
        class="block border-b border-subtle bg-surface-sunken"
    >
        @if ($card['thumbnail'])
            <img src="{{ $card['thumbnail'] }}" alt="" class="aspect-thumbnail w-full object-cover object-top" />
        @else
            <div class="grid aspect-thumbnail place-items-center">
                <dock:monogram
                    size="lg"
                    :color="$card['stack']->color"
                    :initials="$card['stack']->initials()"
                    :label="$card['stack']->label()"
                    decorative
                />
            </div>
        @endif
    </a>

    <dock:card.body class="flex flex-1 flex-col gap-4">
        <div class="flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    @if (in_array($card['project']->slug, $selection['slugs'], true))
                        <dock:checkbox
                            wire:model.live="selected"
                            value="{{ $card['project']->slug }}"
                            :aria-label="__('Select :name', ['name' => $card['project']->name])"
                        />
                    @endif
                    <dock:heading :level="2" size="heading" class="truncate">
                        <dock:link variant="inherit" :href="$card['url']" wire:navigate class="max-w-full truncate">
                            {{ $card['project']->name }}
                        </dock:link>
                    </dock:heading>
                </div>
                <dock:text size="small" class="truncate">
                    {{ $card['stack']->label() }}
                    @if ($card['stack']->version)
                        <span class="tabular-nums">{{ $card['stack']->version }}</span>
                    @endif
                    ·
                    <span title="{{ $card['path'] }}">{{ $card['path'] }}</span>
                </dock:text>
            </div>
            <dock:status :state="$card['state']" :operation="$card['working']" class="max-w-2/3" />
        </div>

        @if ($card['missing'])
            <div>
                <dock:badge tone="danger">{{ __('Folder not found') }}</dock:badge>
            </div>
        @endif

        <dl class="space-y-1">
            <div class="flex items-center justify-between gap-3">
                <dt class="shrink-0 text-small text-muted">{{ __('Address') }}</dt>
                <dd class="min-w-0">
                    <dock:link
                        variant="subtle"
                        wire:click="openSite({{ Js::from($card['project']->slug) }})"
                        class="inline-flex max-w-full items-center gap-1.5 font-mono text-code-inline"
                    >
                        @include('livewire.partials.https-lock', ['secured' => $card['secured']])
                        <span class="truncate">{{ $card['project']->domain() }}</span>
                    </dock:link>
                </dd>
            </div>
            <div class="flex items-center justify-between gap-3">
                <dt class="shrink-0 text-small text-muted">{{ __('Containers') }}</dt>
                <dd class="text-small text-ink tabular-nums">
                    @if ($card['total'] > 0)
                        <span aria-hidden="true">{{ $card['running'] }}/{{ $card['total'] }}</span>
                        <span class="sr-only">
                            {{ __(':running of :total running', ['running' => $card['running'], 'total' => $card['total']]) }}
                        </span>
                        @if ($card['note'])
                            <span class="text-muted">· {{ $card['note'] }}</span>
                        @endif
                    @else
                        <span aria-hidden="true">—</span>
                        <span class="sr-only">{{ __('No containers') }}</span>
                    @endif
                </dd>
            </div>
        </dl>

        @if ($card['notice'])
            <dock:operation-failure
                compact
                :variant="$card['notice']['variant']"
                :message="$card['notice']['message']"
            />
        @endif

        @if ($card['lifecycle'])
            <dock:lifecycle-buttons
                :state="$card['state']"
                compact
                :name="$card['project']->name"
                :target="$card['project']->slug"
                class="mt-auto justify-end"
            />
        @endif
    </dock:card.body>
</dock:card>
