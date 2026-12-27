{{-- Errors --}}
<section id="errores" aria-labelledby="errores-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="errores-titulo">{{ __('Errors') }}</dock:heading>

    <div class="flex flex-wrap gap-2">
        <dock:button wire:click="fail">{{ __('Fail an action') }}</dock:button>
        <dock:button wire:click="$toggle('failingPoll')">{{ __('Fail a poll') }}</dock:button>
    </div>

    <dock:callout variant="danger" :heading="__('The logs could not be read')">
        {{ __('Try again. If it keeps happening, the details are in Dockyard\'s log, in Settings › Maintenance.') }}
        <x-slot:actions>
            <dock:button size="sm">{{ __('Retry') }}</dock:button>
        </x-slot:actions>
    </dock:callout>

    <div>
        <dock:badge tone="neutral" icon="signal">{{ __('Could not check the site') }}</dock:badge>
    </div>

    @if ($failingPoll)
        <div wire:poll.250ms="failInPoll" data-failing-poll></div>
    @endif
</section>
