{{-- Forms --}}
<section id="formularios" aria-labelledby="formularios-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="formularios-titulo">{{ __('Forms') }}</dock:heading>

    <div class="grid gap-6 lg:grid-cols-2">
        <dock:field :label="__('Name')" :description="__('Used as the subdomain.')" :badge="__('Optional')">
            <dock:input wire:model="name" mono />
        </dock:field>

        <dock:field :label="__('Port')" name="port">
            <dock:input type="number" wire:model="port" mono />
        </dock:field>

        <dock:field :label="__('Search')">
            <dock:input type="search" icon="magnifying-glass" size="sm" :placeholder="__('Project name')" />
        </dock:field>

        <dock:field :label="__('Folder')">
            <dock:input value="~/Code/shop" readonly mono />
        </dock:field>

        <dock:field :label="__('Domain')">
            <dock:input.group>
                <dock:input.group.prefix>https://</dock:input.group.prefix>
                <dock:input wire:model="name" mono />
                <dock:input.group.suffix>.localhost</dock:input.group.suffix>
            </dock:input.group>
        </dock:field>

        <dock:field :label="__('Service')">
            <dock:select wire:model.live="service" :placeholder="__('Choose a service')">
                <option value="web">web</option>
                <option value="app">app</option>
                <option value="vite">vite</option>
            </dock:select>
        </dock:field>

        <dock:field :label="__('Notes')" :description="__('Only you see them.')">
            <dock:textarea wire:model="notes" rows="3" />
        </dock:field>

        <dock:field :label="__('Disabled')">
            <dock:input :value="__('Cannot be changed')" disabled />
        </dock:field>
    </div>

    <dock:fieldset :legend="__('Settings')">
        <dock:field :label="__('Stop all on quit')" layout="inline">
            <dock:switch wire:model.live="teardownOnQuit" />
        </dock:field>
        <dock:field :label="__('Disabled switch')" layout="inline">
            <dock:switch disabled />
        </dock:field>
        <dock:field :label="__('I accept that the data is deleted')" layout="inline">
            <dock:checkbox wire:model.live="accepted" />
        </dock:field>
        <dock:field :label="__('Some services chosen')" layout="inline">
            <dock:checkbox indeterminate />
        </dock:field>
        <dock:field :label="__('Disabled checkbox')" layout="inline">
            <dock:checkbox disabled checked />
        </dock:field>
    </dock:fieldset>

    <div class="grid gap-6 lg:grid-cols-2">
        <dock:radio.group :label="__('View')" variant="segmented" wire:model.live="display">
            <dock:radio value="grid" icon="squares-2x2" :label="__('Grid')" />
            <dock:radio value="list" icon="table-cells" :label="__('List')" />
            <dock:radio value="logs" icon="document-text" :label="__('Log')" />
        </dock:radio.group>

        <dock:radio.group :label="__('Protocol')" wire:model.live="tls">
            <dock:radio value="https" label="HTTPS" :description="__('With the certificate of the local CA.')" />
            <dock:radio value="http" label="HTTP" :description="__('Unencrypted; browsers warn about it.')" />
        </dock:radio.group>
    </div>

    <dock:radio.group :label="__('Add-on type')" variant="cards" wire:model.live="addonType">
        <dock:radio value="mysql" icon="circle-stack" label="MySQL" :description="__('Relational database.')" />
        <dock:radio value="redis" icon="server-stack" label="Redis" :description="__('In-memory cache and queues.')" />
        <dock:radio value="mailpit" icon="globe-alt" label="Mailpit" :description="__('Catches outgoing email.')" />
    </dock:radio.group>
</section>
