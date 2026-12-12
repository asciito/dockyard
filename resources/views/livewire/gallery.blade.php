{{--
    Every <dock:…> component in its variants and states (App\Livewire\Gallery). The browser
    tests in tests/Browser check this page for accessibility in light and dark, so a new
    component or state is added to the view of its section (livewire/gallery/) when it is built.
--}}
<div class="flex flex-col gap-12">
    <dock:page-header :title="__('Component gallery')" sticky>
        <x-slot:breadcrumbs>
            <dock:breadcrumbs>
                <dock:breadcrumbs.item :href="route('gallery')">Dockyard</dock:breadcrumbs.item>
                <dock:breadcrumbs.item>{{ __('Gallery') }}</dock:breadcrumbs.item>
            </dock:breadcrumbs>
        </x-slot:breadcrumbs>
        <x-slot:leading>
            <dock:monogram color="#FF2D20" initials="La" label="Laravel" size="lg" />
        </x-slot:leading>
        <x-slot:meta>
            <dock:status state="running" />
        </x-slot:meta>
        <x-slot:description>
            {{ __('The :tag components in all their variants and states.', ['tag' => '<dock:…>']) }}
        </x-slot:description>
        <x-slot:actions>
            <dock:button icon="arrow-path">{{ __('Restart') }}</dock:button>
            <dock:button variant="primary" icon="play">{{ __('Start') }}</dock:button>
        </x-slot:actions>
    </dock:page-header>

    @include('livewire.gallery.text')

    @include('livewire.gallery.actions')

    @include('livewire.gallery.forms')

    @include('livewire.gallery.containers')

    @include('livewire.gallery.state')

    @include('livewire.gallery.data')

    @include('livewire.gallery.overlays')

    @include('livewire.gallery.menu-bar')

    @include('livewire.gallery.errors')
</div>
