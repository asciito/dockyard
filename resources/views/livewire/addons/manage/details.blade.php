{{-- The values to copy of a connection ($details). A secret one stays hidden until asked; copying still takes the real value. --}}
<dock:detail-list columns="2">
    @foreach ($details as $detail)
        <dock:detail-row :label="$detail['label']" mono :copy="$detail['value']">
            @if ($detail['secret'])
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
