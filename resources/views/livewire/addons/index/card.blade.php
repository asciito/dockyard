{{-- An add-on: its state, where it listens and its quick actions. The name and «Conexión» open its panel. --}}
<dock:card wire:key="addon-{{ $card['addon']->key }}" class="flex flex-col">
    <dock:card.body class="flex flex-1 flex-col gap-4">
        <div class="flex items-start gap-3">
            <dock:monogram
                :color="$card['addon']->type->color()"
                :initials="$card['addon']->type->initials()"
                :label="$card['addon']->type->label()"
                decorative
            />
            <div class="min-w-0 flex-1">
                <dock:heading :level="2" size="heading" class="truncate">
                    <dock:link
                        variant="inherit"
                        wire:click="manage({{ Js::from($card['addon']->key) }})"
                        class="max-w-full truncate text-start"
                    >
                        {{ $card['addon']->name }}
                    </dock:link>
                </dock:heading>
                <dock:text size="small" class="truncate">
                    {{ $card['addon']->type->label() }} · {{ $card['addon']->version }}
                </dock:text>
            </div>
            <dock:status :state="$card['state']" :operation="$card['working']" class="max-w-2/3" />
        </div>

        <dl class="space-y-1">
            @foreach ($card['ports'] as $label => $address)
                <div class="flex justify-between gap-3">
                    <dt class="shrink-0 text-small text-muted">{{ $label }}</dt>
                    <dd class="truncate font-mono text-code-inline text-ink">{{ $address }}</dd>
                </div>
            @endforeach
            @if ($card['note'])
                <div class="flex justify-between gap-3">
                    <dt class="shrink-0 text-small text-muted">{{ __('Container') }}</dt>
                    <dd class="text-small text-ink">{{ $card['note'] }}</dd>
                </div>
            @endif
        </dl>

        @if ($card['failure'] !== null)
            <dock:operation-failure compact :message="$card['failure']" />
        @endif

        <div class="mt-auto flex items-center gap-1">
            <dock:button size="sm" icon="key" wire:click="manage({{ Js::from($card['addon']->key) }})">
                {{ __('Connection') }}
            </dock:button>
            @if ($card['opensInClient'])
                <dock:button
                    size="sm"
                    variant="ghost"
                    icon="table-cells"
                    wire:click="$dispatchTo('addons.open-in-client', {{ Js::from($openInClient) }}, { key: {{ Js::from($card['addon']->key) }} })"
                >
                    {{ $client }}
                </dock:button>
            @endif
            @if ($card['opensConsole'])
                <dock:button
                    size="sm"
                    variant="ghost"
                    icon="arrow-top-right-on-square"
                    wire:click="openAddonConsole({{ Js::from($card['addon']->key) }})"
                >
                    {{ __('Open') }}
                </dock:button>
            @endif
            @if ($card['lifecycle'])
                <dock:lifecycle-buttons
                    :state="$card['state']"
                    compact
                    :name="$card['addon']->name"
                    :target="$card['addon']->key"
                    class="ms-auto"
                />
            @endif
        </div>
    </dock:card.body>
</dock:card>
