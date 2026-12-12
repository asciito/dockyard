{{-- Text and icons --}}
<section id="texto" aria-labelledby="texto-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="texto-titulo">{{ __('Text and icons') }}</dock:heading>

    <div class="flex flex-col gap-3">
        <dock:heading level="3" size="display">{{ __('Display heading') }}</dock:heading>
        <dock:heading level="3" size="title">{{ __('Title heading') }}</dock:heading>
        <dock:heading level="3">{{ __('Heading heading') }}</dock:heading>
    </div>

    <div class="flex flex-col gap-2">
        <dock:text>{{ __('Body text, in the default muted tone.') }}</dock:text>
        <dock:text tone="ink">{{ __('Text in ink.') }}</dock:text>
        <dock:text tone="success">{{ __('Success text.') }}</dock:text>
        <dock:text tone="warning">{{ __('Warning text.') }}</dock:text>
        <dock:text tone="danger">{{ __('Error text.') }}</dock:text>
        <dock:text size="small">{{ __('Small text.') }}</dock:text>
        <dock:text size="caption">{{ __('Caption text.') }}</dock:text>
        <dock:text size="small" mono>~/Code/shop</dock:text>
    </div>

    <div class="flex flex-wrap items-center gap-4">
        <dock:link href="#texto">{{ __('Link') }}</dock:link>
        <dock:link href="#texto" variant="subtle">{{ __('Subtle link') }}</dock:link>
        <dock:link href="https://laravel.com" external>{{ __('External link') }}</dock:link>
        <dock:link wire:click="toast('info')">{{ __('Link as a button') }}</dock:link>
        <dock:link href="#texto" variant="inherit">{{ __('Link in a title') }}</dock:link>
    </div>

    <dock:separator />
    <dock:separator :label="__('or')" />

    <div class="flex items-center gap-4">
        <dock:icon name="lock-closed" />
        <dock:icon name="check-circle" variant="mini" />
        <dock:icon name="server-stack" variant="outline" />
        <dock:icon name="exclamation-triangle" variant="mini" :label="__('Warning')" />
        <dock:icon name="loading" :label="__('Loading')" />
        <dock:separator orientation="vertical" />
        <dock:text as="span">{{ __('Vertical separator') }}</dock:text>
    </div>
</section>
