{{-- The menu bar window follows the content height, like a native menu, and refreshes each time it opens. --}}
<dock:menubar-shell x-on:focus.window="$wire.$refresh()">
    @include('livewire.partials.poll', ['pollKey' => 'menubar'])

    <dock:menubar.row :meta="$summary" class="font-medium" wire:click="openApp">Dockyard</dock:menubar.row>

    <dock:menubar.separator />

    @if ($unreadable)
        <dock:menubar.row wire:click="openApp">{{ __('Open Dockyard…') }}</dock:menubar.row>
    @else
        <div role="none" class="max-h-80 scrollbar-thin overflow-y-auto">
            <dock:menubar.section :title="__('Projects')">
                @forelse ($projects as $project)
                    <dock:menubar.row
                        wire:key="menubar-project-{{ $project['slug'] }}"
                        :state="$project['state']"
                        :meta="$project['meta']"
                        title="{{ $project['url'] }}"
                        wire:click="openSite({{ Js::from($project['slug']) }})"
                    >
                        {{ $project['name'] }}
                        <x-slot:actions>
                            @if ($project['toggle'])
                                <dock:button
                                    variant="menu"
                                    square
                                    :icon="$project['toggle']['icon']"
                                    :label="$project['toggle']['label']"
                                    wire:click="toggleProject({{ Js::from($project['slug']) }})"
                                />
                            @endif

                            <dock:button
                                variant="menu"
                                square
                                icon="chevron-right"
                                :label="__('Details of :name', ['name' => $project['name']])"
                                wire:click="openProject({{ Js::from($project['slug']) }})"
                            />
                        </x-slot:actions>
                    </dock:menubar.row>
                @empty
                    <dock:menubar.row disabled>{{ __('No projects') }}</dock:menubar.row>
                @endforelse
            </dock:menubar.section>

            <dock:menubar.section :title="__('Add-ons')">
                @forelse ($addons as $addon)
                    <dock:menubar.row
                        wire:key="menubar-addon-{{ $addon['key'] }}"
                        :state="$addon['state']"
                        :meta="$addon['meta']"
                        wire:click="openAddon({{ Js::from($addon['key']) }})"
                    >
                        {{ $addon['name'] }}
                        <x-slot:actions>
                            @if ($addon['console'])
                                <dock:button
                                    variant="menu"
                                    square
                                    icon="arrow-top-right-on-square"
                                    :label="__('Open :name in the browser', ['name' => $addon['name']])"
                                    wire:click="openAddonConsole({{ Js::from($addon['key']) }})"
                                />
                            @endif

                            @if ($addon['toggle'])
                                <dock:button
                                    variant="menu"
                                    square
                                    :icon="$addon['toggle']['icon']"
                                    :label="$addon['toggle']['label']"
                                    wire:click="toggleAddon({{ Js::from($addon['key']) }})"
                                />
                            @endif
                        </x-slot:actions>
                    </dock:menubar.row>
                @empty
                    <dock:menubar.row wire:click="openApp('addons.index')">
                        {{ __('Add MySQL, PostgreSQL, Redis, S3…') }}
                    </dock:menubar.row>
                @endforelse
            </dock:menubar.section>
        </div>

        <dock:menubar.separator />

        @if ($canAct)
            <dock:menubar.row :disabled="$router['disabled']" wire:click="toggleRouter">
                {{ $router['label'] }}
            </dock:menubar.row>
            <dock:menubar.row :disabled="$teardown['disabled']" wire:click="teardown">
                {{ $teardown['label'] }}
            </dock:menubar.row>

            <dock:menubar.separator />
        @endif

        <dock:menubar.row wire:click="openApp('addons.index')">{{ __('Add-ons…') }}</dock:menubar.row>
        <dock:menubar.row wire:click="openApp('settings')">{{ __('Settings…') }}</dock:menubar.row>
    @endif

    <dock:menubar.separator />

    <dock:menubar.row :meta="$quit['meta']" :disabled="$quit['disabled']" wire:click="quit">
        {{ $quit['label'] }}
    </dock:menubar.row>
</dock:menubar-shell>
