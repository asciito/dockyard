<div>
    @include('livewire.partials.poll', ['pollKey' => 'project'])

    <dock:tab.group wire:model.live="tab" class="space-y-6">
        <dock:page-header :title="$project->name" sticky>
            <x-slot:breadcrumbs>
                <dock:breadcrumbs>
                    <dock:breadcrumbs.item :href="route('projects.index')" wire:navigate>
                        {{ __('Projects') }}
                    </dock:breadcrumbs.item>
                    <dock:breadcrumbs.item>{{ $project->name }}</dock:breadcrumbs.item>
                </dock:breadcrumbs>
            </x-slot:breadcrumbs>

            <x-slot:leading>
                <dock:monogram
                    :color="$stack->color"
                    :initials="$stack->initials()"
                    :label="$stack->label()"
                    size="lg"
                    decorative
                />
            </x-slot:leading>

            <x-slot:meta>
                <dock:status :state="$state" :operation="$busy ? $operation->labelText() : null" />
                @if ($note)
                    <dock:text as="span" size="small">{{ $note }}</dock:text>
                @endif
                @if ($site)
                    <div class="inline-flex items-center">
                        <span>
                            <dock:tooltip :content="$site->hint">
                                <dock:badge :tone="$site->tone" :icon="$site->icon">{{ $site->label }}</dock:badge>
                            </dock:tooltip>
                        </span>
                    </div>
                @endif
                @if ($shared)
                    <dock:badge tone="warning" icon="signal">{{ __('Shared') }}</dock:badge>
                @endif
            </x-slot:meta>

            <x-slot:description>
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <dock:link
                        variant="subtle"
                        wire:click="openSite({{ Js::from($project->slug) }})"
                        class="inline-flex items-center gap-1 font-mono text-code-inline"
                    >
                        @include('livewire.partials.https-lock')
                        {{ $url }}
                    </dock:link>
                    <span>
                        · {{ $stack->label() }}
                        @if ($stack->version)
                            {{ $stack->version }}
                        @endif
                    </span>
                    @if ($stack->framework && $stack->languageLabel)
                        <span>
                            · {{ $stack->languageLabel }}
                            @if ($stack->runtimeVersion)
                                {{ $stack->runtimeVersion }}
                            @endif
                        </span>
                    @endif
                </div>
            </x-slot:description>

            <x-slot:actions>
                @if ($lifecycle)
                    <dock:lifecycle-buttons :state="$state" />
                @endif
                <dock:button
                    icon="arrow-top-right-on-square"
                    wire:click="openSite({{ Js::from($project->slug) }})"
                    >{{ __('Open') }}</dock:button
                >
            </x-slot:actions>

            <x-slot:tabs>
                <dock:tabs :label="__('Sections of :name', ['name' => $project->name])">
                    <dock:tab name="overview" icon="squares-2x2">{{ __('Overview') }}</dock:tab>
                    <dock:tab name="services" icon="server-stack">
                        {{ __('Services') }}
                        @if ($serviceWarnings)
                            <dock:state-dot state="partial" size="sm" :label="__(', a service needs attention')" />
                        @endif
                    </dock:tab>
                    <dock:tab name="compose" icon="document-text">
                        {{ __('Compose') }}
                        @if ($composeErrors !== [])
                            <dock:state-dot state="partial" size="sm" :label="__(', the compose file has problems')" />
                        @endif
                    </dock:tab>
                    <dock:tab name="logs" icon="command-line">{{ __('Logs') }}</dock:tab>
                    <dock:tab name="activity" icon="clock">
                        {{ __('Activity') }}
                        @if ($busy)
                            <dock:state-dot state="busy" size="sm" :label="__(', operation in progress')" />
                        @endif
                    </dock:tab>
                    <dock:tab name="routing" icon="globe-alt">{{ __('Caddy') }}</dock:tab>
                </dock:tabs>
            </x-slot:tabs>
        </dock:page-header>

        @if ($dockerCallout)
            <dock:docker-callout
                :machine="$dockerCallout['machine']"
                :starting="$dockerCallout['starting']"
                :recovering="$dockerCallout['recovering']"
                :failure="$dockerCallout['failure']"
            />
        @endif

        @include('livewire.projects.show.notices')

        {{-- Each tab is a component of its own, mounted only while it is on screen. --}}
        <dock:tab.panel name="overview">
            @if ($active === 'overview')
                <livewire:projects.show.overview :slug="$project->slug" :busy="$busy" :key="$overviewKey" />
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
        <dock:tab.panel name="services">
            @if ($active === 'services')
                <livewire:projects.show.services
                    :slug="$project->slug"
                    :busy="$busy"
                    :key="'project-services-'.$project->slug"
                />
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
        <dock:tab.panel name="compose">
            @if ($active === 'compose')
                <livewire:projects.show.compose
                    :slug="$project->slug"
                    :busy="$busy"
                    :key="'project-compose-'.$project->slug"
                />
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
        <dock:tab.panel name="logs">
            @if ($active === 'logs')
                @include('livewire.projects.show.logs')
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
        <dock:tab.panel name="activity">
            @if ($active === 'activity')
                <livewire:projects.show.activity
                    :slug="$project->slug"
                    :busy="$busy"
                    :key="'project-activity-'.$project->slug"
                />
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
        <dock:tab.panel name="routing">
            @if ($active === 'routing')
                <livewire:projects.show.caddy
                    :slug="$project->slug"
                    :busy="$busy"
                    :key="'project-caddy-'.$project->slug"
                />
            @else
                @include('livewire.projects.show.loading')
            @endif
        </dock:tab.panel>
    </dock:tab.group>

    {{-- Change the domain (docs/diseno/patrones.md#confirmar-con-un-dato). Not a confirm-modal: it holds the new name. --}}
    <dock:modal
        wire:model="renaming"
        role="alertdialog"
        :title="__('Change the domain of :name?', ['name' => $project->name])"
        :description="$project->https
            ? __(':domain will stop answering and the certificate will be issued again on start. If it is running, it stops: start it again with the new domain. The folder, its compose file and its volumes are not touched.', ['domain' => $project->domain()])
            : __(':domain will stop answering. If it is running, it stops: start it again with the new domain. The folder, its compose file and its volumes are not touched.', ['domain' => $project->domain()])"
    >
        <form wire:submit="rename">
            <dock:field
                :label="__('New name')"
                :description="$renamedDomain ? __('It will be at :domain', ['domain' => $renamedDomain]) : __('Type a name with letters or digits.')"
            >
                <dock:input wire:model.live.debounce.250ms="newName" autofocus />
            </dock:field>
        </form>
        <x-slot:footer>
            <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="primary" wire:click="rename">{{ __('Change domain') }}</dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
