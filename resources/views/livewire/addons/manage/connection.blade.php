<div class="space-y-5">
    <div>
        <dock:radio.group :label="__('Connect')" variant="segmented" size="sm" wire:model.live="context">
            <dock:radio value="network" icon="server-stack" :label="__('From containers')" />
            <dock:radio value="mac" icon="computer-desktop" :label="__('From your Mac')" />
        </dock:radio.group>

        <dock:text size="small" class="mt-3">
            @if ($context === 'mac')
                {{ __('For clients on your Mac (TablePlus, artisan outside Docker…). It only listens on 127.0.0.1.') }}
            @else
                {{ $reach }}
            @endif
        </dock:text>
    </div>

    <dock:detail-list columns="2">
        @foreach ($details as $detail)
            <dock:detail-row :label="$detail['label']" mono :copy="$detail['value']">
                @if ($detail['secret'])
                    {{-- Hidden until asked; copying still takes the real value. --}}
                    <span x-data="{ shown: false }" class="inline-flex items-center gap-2">
                        <span x-show="shown" x-cloak>{{ $detail['value'] }}</span>
                        <span x-show="!shown">
                            <span aria-hidden="true">••••••••</span>
                            <span class="sr-only">{{ __('Hidden') }}</span>
                        </span>
                        <dock:button
                            size="xs"
                            variant="ghost"
                            square
                            icon="eye"
                            :label="__('Show :field', ['field' => $detail['label']])"
                            aria-pressed="false"
                            x-bind:aria-pressed="shown"
                            x-on:click="shown = !shown"
                        />
                    </span>
                @else
                    {{ $detail['value'] }}
                @endif
            </dock:detail-row>
        @endforeach
    </dock:detail-list>

    <dock:code :code="$connection->dotenv()" language="dotenv" />

    @if ($context !== 'mac')
        <div class="space-y-2">
            <dock:text size="small">
                {{ __('A project that is not registered in Dockyard? Connect it to the shared network:') }}
            </dock:text>
            <dock:code :code="$joinSnippet" language="yaml" />
        </div>
    @endif
</div>
