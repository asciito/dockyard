{{-- State and domain --}}
<section id="estado" aria-labelledby="estado-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="estado-titulo">{{ __('State and domain') }}</dock:heading>

    <div class="flex flex-wrap items-center gap-3">
        @foreach (['running', 'partial', 'stopped', 'unknown', 'failed'] as $state)
            <dock:status :state="$state" />
        @endforeach
        <dock:status state="stopped" :operation="__('Starting')" />
    </div>

    <div class="flex flex-wrap items-center gap-4">
        @foreach ($stateWords as $state => $word)
            @foreach (['sm', 'md', 'lg'] as $size)
                <dock:state-dot :state="$state" :size="$size" :label="__('Router: :detail', ['detail' => $word])" />
            @endforeach
        @endforeach
        <dock:state-dot state="running" size="lg" ping :label="__('Router: running')" />
    </div>

    <div class="flex flex-col gap-3">
        <dock:operation-failure
            :message="__(
                'There is no internet connection, or the server did not answer. Check your connection and try again.',
            )"
        >
            <x-slot:actions>
                <dock:button size="sm">{{ __('View log') }}</dock:button>
            </x-slot:actions>
        </dock:operation-failure>
        <dock:operation-failure
            variant="warning"
            :message="__('macOS does not trust the local certificate authority yet.')"
        />
        <dock:operation-failure
            compact
            :message="__(
                'There is no internet connection, or the server did not answer. Check your connection and try again.',
            )"
        />
        <dock:operation-failure compact variant="warning" :message="__('macOS does not trust the local CA yet.')" />
        <dock:docker-callout />
        <dock:docker-callout machine recovering />
        <dock:docker-callout machine failure="vz: the virtual machine failed to boot" />
    </div>

    <dock:card>
        <dock:card.body>
            <div class="flex flex-col divide-y divide-subtle">
                <dock:check-row
                    state="ok"
                    title="Docker"
                    :description="__(':runtime, running.', ['runtime' => 'Colima 0.8'])"
                />
                <dock:check-row
                    state="warning"
                    :title="__('Local certificate authority')"
                    :description="__('Created, but macOS does not trust it yet.')"
                >
                    <dock:button size="sm">{{ __('Trust') }}</dock:button>
                </dock:check-row>
                <dock:check-row
                    state="error"
                    :title="__('Port :port', ['port' => 443])"
                    :description="__('Another process uses it.')"
                />
                <dock:check-row
                    state="missing"
                    :title="__('dockyard command')"
                    :description="__('It is not installed.')"
                />
                <dock:check-row
                    state="checking"
                    :title="__('Resolution of :domain', ['domain' => '.localhost'])"
                    :description="__('Checking…')"
                />
            </div>
        </dock:card.body>
    </dock:card>

    <div class="flex flex-wrap items-center gap-3">
        <dock:monogram color="#FF2D20" initials="La" label="Laravel" size="sm" />
        <dock:monogram color="#646CFF" initials="Vi" label="Vite" />
        <dock:monogram color="#4479A1" initials="My" label="MySQL" size="lg" />
        <dock:monogram color="#DC382D" initials="Re" label="Redis" decorative />
        <dock:text as="span" tone="ink">Redis</dock:text>
        <dock:monogram neutral initials="Sh" label="shop" />
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <dock:clickable-card wire:click="toast('info')" class="flex items-center gap-3">
            <dock:monogram color="#4479A1" initials="My" label="MySQL" decorative />
            <span class="text-heading text-ink">{{ __('Clickable card') }}</span>
        </dock:clickable-card>
    </div>

    <dock:code language="yaml" max-height="sm" :code="$this->composeExample" />
    <dock:code
        language="log"
        :label="__('Log of :name', ['name' => 'shop'])"
        :copy="false"
        scroll-to-end
        :code="$this->logExample"
    />
    <dock:live-log :log="$this->logExample" :label="__('Log of :name', ['name' => 'mysql'])" max-height="sm" />
    <dock:live-log :log="$this->logExample" status="failed" max-height="sm" />
    <dock:live-log log="" />
</section>
