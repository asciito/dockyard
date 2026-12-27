<div>
    @include('livewire.partials.poll', ['pollKey' => 'overview'])

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            @include('livewire.projects.show.overview.containers')

            <dock:card>
                <dock:card.header
                    :title="__('Routing')"
                    :description="__('Which container and port Caddy sends the requests to.')"
                />
                <dock:card.body>
                    <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                        <dock:field :label="__('Display name')" name="name" class="sm:col-span-2">
                            <dock:input wire:model="name" />
                        </dock:field>
                        <dock:field :label="__('Web service')" name="upstreamService">
                            <dock:select wire:model.live="upstreamService">
                                @foreach ($services as $service)
                                    <option value="{{ $service }}">{{ $service }}</option>
                                @endforeach
                            </dock:select>
                        </dock:field>
                        <dock:field :label="__('Container port')" name="upstreamPort">
                            <dock:input wire:model="upstreamPort" type="number" min="1" max="65535" mono />
                        </dock:field>
                        <div class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                            <dock:text size="small" mono>{{ $route }}</dock:text>
                            <dock:button type="submit" variant="primary">{{ __('Save') }}</dock:button>
                        </div>
                    </form>
                </dock:card.body>
            </dock:card>
        </div>

        <div class="space-y-6">
            @include('livewire.projects.show.overview.preview')
            <livewire:projects.show.sharing
                :slug="$project->slug"
                :busy="$busy"
                :key="'project-sharing-'.$project->slug"
            />
            @include('livewire.projects.show.overview.https')

            <dock:card>
                <dock:card.header
                    :title="__('Start when Dockyard opens')"
                    :description="__('It starts when Dockyard opens, after the router and the marked add-ons.')"
                >
                    <x-slot:actions>
                        <dock:switch
                            :checked="$project->start_on_launch"
                            wire:click="toggleStartOnLaunch"
                            :aria-label="__('Start when Dockyard opens')"
                        />
                    </x-slot:actions>
                </dock:card.header>
            </dock:card>
            @include('livewire.projects.show.overview.folder')

            {{-- Domain: changing it is the only way the slug changes (rename). The page holds its dialog. --}}
            <dock:card>
                <dock:card.header
                    :title="__('Domain')"
                    :description="__('It answers at :domain. Changing it also changes the project name; the folder and its compose file are not touched.', ['domain' => $project->domain()])"
                />
                <dock:card.body>
                    <dock:button
                        size="sm"
                        variant="secondary"
                        icon="globe-alt"
                        wire:click="$parent.openRename()"
                        :disabled="$busy"
                    >
                        {{ __('Change domain…') }}
                    </dock:button>
                </dock:card.body>
            </dock:card>

            {{-- Danger zone --}}
            <dock:card>
                <dock:card.header
                    :title="__('Remove project')"
                    :description="__(
                        'Stops the containers and deletes the registration, the Caddy site and the certificate. Your folder is not changed.',
                    )"
                />
                <dock:card.body>
                    <dock:button
                        size="sm"
                        variant="danger-ghost"
                        icon="trash"
                        wire:click="$set('confirmingRemove', true)"
                        :disabled="$busy"
                    >
                        {{ __('Remove from Dockyard') }}
                    </dock:button>
                </dock:card.body>
            </dock:card>
        </div>
    </div>

    {{-- Remove. Not a confirm-modal: it holds the option to leave the containers running. --}}
    <dock:modal
        wire:model="confirmingRemove"
        role="alertdialog"
        :title="__('Remove :name?', ['name' => $project->name])"
        :description="__(
            'Its registration, Caddy site, certificate and thumbnail are deleted. The folder :path is not changed.',
            ['path' => $path],
        )"
    >
        <dock:field
            :label="__('Leave the containers running')"
            :description="$generated
                ? __(
                      'Without this, its containers are stopped and, since Dockyard generated its compose file, its volumes are deleted.',
                  )
                : __('Without this, its containers are stopped.')"
            layout="inline"
        >
            <dock:checkbox wire:model="keepRunning" />
        </dock:field>
        <x-slot:footer>
            <dock:button variant="ghost" autofocus x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="danger" icon="trash" wire:click="remove">{{ __('Remove') }}</dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
