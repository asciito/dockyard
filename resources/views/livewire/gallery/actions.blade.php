{{-- Actions --}}
<section id="acciones" aria-labelledby="acciones-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="acciones-titulo">{{ __('Actions') }}</dock:heading>

    @foreach (['md', 'sm', 'xs'] as $size)
        <div class="flex flex-wrap items-center gap-3">
            <dock:button :size="$size" variant="primary" icon="play">{{ __('Start') }}</dock:button>
            <dock:button :size="$size">{{ __('Secondary') }}</dock:button>
            <dock:button :size="$size" variant="ghost">{{ __('Cancel') }}</dock:button>
            <dock:button :size="$size" variant="danger">{{ __('Delete') }}</dock:button>
            <dock:button :size="$size" variant="danger-ghost" icon="trash">{{ __('Delete') }}</dock:button>
            <dock:button :size="$size" icon-trailing="chevron-right">{{ __('Next') }}</dock:button>
            <dock:button :size="$size" square icon="arrow-path" :label="__('Restart')" />
        </div>
    @endforeach

    <div class="flex flex-wrap items-center gap-3">
        <dock:button variant="primary" loading="true">{{ __('Starting') }}</dock:button>
        <dock:button loading="true">{{ __('Saving') }}</dock:button>
        <dock:button variant="primary" disabled>{{ __('Disabled') }}</dock:button>
        <dock:button disabled>{{ __('Disabled') }}</dock:button>
        <dock:button
            href="#acciones"
            icon="arrow-top-right-on-square"
            >{{ __('Link that looks like a button') }}</dock:button
        >
        <dock:button
            wire:click="toast('success')"
            >{{ __('With :directive', ['directive' => 'wire:click']) }}</dock:button
        >
    </div>

    <dock:button.group :label="__('Lifecycle')">
        <dock:button icon="arrow-path">{{ __('Restart') }}</dock:button>
        <dock:button icon="stop">{{ __('Stop') }}</dock:button>
        <dock:button icon="power">{{ __('Power off') }}</dock:button>
    </dock:button.group>

    <div class="flex flex-wrap items-center gap-3">
        <dock:lifecycle-buttons state="stopped" />
        <dock:lifecycle-buttons state="running" />
        <dock:lifecycle-buttons state="running" size="sm" />
        <dock:lifecycle-buttons state="stopped" compact name="blog" target="blog" />
        <dock:lifecycle-buttons state="running" compact name="blog" target="blog" />
        <dock:lifecycle-buttons state="running" compact name="queue" target="queue" disabled running="restart" />
    </div>
</section>
