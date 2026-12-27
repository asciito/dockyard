{{-- Containers --}}
<section id="contenedores" aria-labelledby="contenedores-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="contenedores-titulo">{{ __('Containers') }}</dock:heading>

    <div class="grid gap-6 lg:grid-cols-2">
        <dock:card>
            <dock:card.header :title="__('Card')" :description="__('Normal density, with actions.')" :level="3">
                <x-slot:actions>
                    <dock:button size="sm" icon="arrow-path">{{ __('Refresh') }}</dock:button>
                </x-slot:actions>
            </dock:card.header>
            <dock:card.body>
                <dock:detail-list>
                    <dock:detail-row :label="__('Folder')" mono copy="/Users/dev/Code/shop"
                        >~/Code/shop</dock:detail-row
                    >
                    <dock:detail-row :label="__('Port')" mono>8080</dock:detail-row>
                    <dock:detail-row label="HTTPS">
                        <dock:badge tone="success" icon="lock-closed">{{ __('Active') }}</dock:badge>
                    </dock:detail-row>
                </dock:detail-list>
            </dock:card.body>
            <dock:card.footer>
                <dock:button size="sm" variant="ghost">{{ __('Cancel') }}</dock:button>
                <dock:button size="sm" variant="primary">{{ __('Save') }}</dock:button>
            </dock:card.footer>
        </dock:card>

        <dock:card density="compact">
            <dock:card.header :title="__('Compact card')" :level="3" />
            <dock:card.body>
                <div aria-busy="true" class="flex flex-col gap-3">
                    <dock:skeleton class="aspect-video w-full" />
                    <dock:skeleton class="h-4 w-2/3" />
                </div>
            </dock:card.body>
        </dock:card>

        <dock:card density="compact">
            <dock:card.header :title="__('Details in two columns')" :level="3" />
            <dock:card.body>
                <dock:detail-list columns="2">
                    <dock:detail-row label="Host" mono copy="mysql">mysql</dock:detail-row>
                    <dock:detail-row :label="__('Port')" mono copy="3306">3306</dock:detail-row>
                    <dock:detail-row :label="__('Database')" mono copy="dockyard">dockyard</dock:detail-row>
                </dock:detail-list>
                <dock:copy-field :label="__('Address')" value="https://calm-river.trycloudflare.com">
                    <dock:link external href="#contenedores">{{ __('Open') }}</dock:link>
                </dock:copy-field>
            </dock:card.body>
        </dock:card>
    </div>

    <div class="flex flex-col gap-3">
        <dock:callout :heading="__('The router uses port :port', ['port' => 443])">
            {{ __('Any other server on that port prevents it.') }}
        </dock:callout>
        <dock:callout variant="success" :heading="__('Certificate issued')" />
        <dock:callout variant="warning" :heading="__('Pending changes')" live="polite">
            {{ __('The Caddy configuration changed since it was last applied.') }}
        </dock:callout>
        <dock:callout variant="danger" :heading="__('The last operation failed')">
            {{ __('Could not start :name.', ['name' => 'shop']) }}
            <x-slot:actions>
                <dock:button size="sm">{{ __('View log') }}</dock:button>
            </x-slot:actions>
        </dock:callout>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        @foreach (['neutral', 'accent', 'success', 'warning', 'danger', 'info'] as $tone)
            <dock:badge :tone="$tone">{{ ucfirst($tone) }}</dock:badge>
            <dock:badge :tone="$tone" size="md" dot>{{ ucfirst($tone) }}</dock:badge>
        @endforeach
        <dock:badge tone="info" icon="loading">{{ __('Checking') }}</dock:badge>
    </div>

    <dock:card>
        <dock:empty-state
            icon="squares-2x2"
            :title="__('No projects yet')"
            :description="__('Add a folder with its :file.', ['file' => 'docker-compose.yml'])"
            :level="3"
        >
            <dock:button variant="primary" icon="plus">{{ __('Add project') }}</dock:button>
        </dock:empty-state>
    </dock:card>
</section>
