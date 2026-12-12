{{-- Data and navigation --}}
<section id="datos" aria-labelledby="datos-titulo" class="flex flex-col gap-6">
    <dock:heading level="2" id="datos-titulo">{{ __('Data and navigation') }}</dock:heading>

    <dock:table :label="__('Containers')">
        <dock:table.columns>
            <dock:table.column>{{ __('Service') }}</dock:table.column>
            <dock:table.column>{{ __('State') }}</dock:table.column>
            <dock:table.column align="end">{{ __('Ports') }}</dock:table.column>
        </dock:table.columns>
        <dock:table.rows>
            <dock:table.row>
                <dock:table.cell>web</dock:table.cell>
                <dock:table.cell><dock:status state="running" /></dock:table.cell>
                <dock:table.cell align="end">80</dock:table.cell>
            </dock:table.row>
            <dock:table.row>
                <dock:table.cell>db</dock:table.cell>
                <dock:table.cell><dock:status state="stopped" /></dock:table.cell>
                <dock:table.cell align="end">5432</dock:table.cell>
            </dock:table.row>
        </dock:table.rows>
    </dock:table>

    <dock:tab.group wire:model.live="tab">
        <dock:tabs :label="__('Project detail')">
            <dock:tab name="overview" icon="squares-2x2">{{ __('Overview') }}</dock:tab>
            <dock:tab name="compose" icon="code-bracket">Compose</dock:tab>
            <dock:tab name="activity" icon="clock">
                {{ __('Activity') }}
                <dock:state-dot state="busy" size="sm" :label="__(', operation in progress')" />
            </dock:tab>
        </dock:tabs>
        <dock:tab.panel name="overview" class="pt-4">
            <dock:text>{{ __('Overview panel.') }}</dock:text>
        </dock:tab.panel>
        <dock:tab.panel name="compose" class="pt-4">
            <dock:text>{{ __('Compose panel.') }}</dock:text>
        </dock:tab.panel>
        <dock:tab.panel name="activity" class="pt-4">
            <dock:text>{{ __('Activity panel.') }}</dock:text>
        </dock:tab.panel>
    </dock:tab.group>

    <div x-data="{ side: 'env' }">
        <dock:tab.group x-model="side">
            <dock:tabs variant="segmented" size="sm" :label="__('Connection')">
                <dock:tab name="env">.env</dock:tab>
                <dock:tab name="url">URL</dock:tab>
            </dock:tabs>
            <dock:tab.panel name="env" class="pt-3">
                <dock:text size="small" mono>DB_HOST=mysql</dock:text>
            </dock:tab.panel>
            <dock:tab.panel name="url" class="pt-3">
                <dock:text size="small" mono>mysql://root@mysql:3306</dock:text>
            </dock:tab.panel>
        </dock:tab.group>
    </div>

    <dock:stepper
        :label="__('Example progress')"
        class="max-w-sidebar-width"
        :steps="[
            ['key' => 'docker', 'label' => 'Docker', 'state' => 'completed'],
            ['key' => 'resources', 'label' => __('Resources'), 'state' => 'current'],
            ['key' => 'install', 'label' => __('Install'), 'state' => 'skipped'],
            ['key' => 'checks', 'label' => __('Checks'), 'state' => 'pending'],
        ]"
    />
</section>
