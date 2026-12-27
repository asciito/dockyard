<div>
    @include('livewire.partials.poll', ['pollKey' => 'addon-panel'])

    {{-- The tab group wraps the panel, because its tabs sit in the fixed header and its sections below. --}}
    <dock:tab.group wire:model.live="panel">
        <dock:modal
            wire:model.live="open"
            variant="flyout"
            :title="$model->name"
            :description="$model->type->label().' · '.$model->image()"
        >
            <x-slot:header class="space-y-4">
                @include('livewire.addons.manage.header')
            </x-slot:header>

            @if ($failure !== null)
                <dock:operation-failure :message="$failure" class="mb-4">
                    <x-slot:actions>
                        <dock:button size="sm" wire:click="$set('panel', 'logs')">{{ __('View log') }}</dock:button>
                    </x-slot:actions>
                </dock:operation-failure>
            @endif

            {{-- Connection, Databases and Settings are components of their own, mounted only while on screen. All get $busy: it is reactive in every section, and one the panel does not pass would arrive as null. --}}
            <dock:tab.panel name="connection">
                @if ($panel === 'connection')
                    <livewire:addons.manage.connection
                        :addon="$model->key"
                        :busy="$busy"
                        :key="'addon-connection-'.$model->key"
                    />
                @else
                    @include('livewire.addons.manage.loading')
                @endif
            </dock:tab.panel>
            @if ($model->type->isDatabase())
                <dock:tab.panel name="databases">
                    @if ($panel === 'databases')
                        <livewire:addons.manage.databases
                            :addon="$model->key"
                            :busy="$busy"
                            :client="$client"
                            :key="'addon-databases-'.$model->key"
                        />
                    @else
                        @include('livewire.addons.manage.loading')
                    @endif
                </dock:tab.panel>
            @endif
            <dock:tab.panel name="settings">
                @if ($panel === 'settings')
                    <livewire:addons.manage.settings
                        :addon="$model->key"
                        :busy="$busy"
                        :key="'addon-settings-'.$model->key"
                    />
                @else
                    @include('livewire.addons.manage.loading')
                @endif
            </dock:tab.panel>
            <dock:tab.panel name="logs" class="space-y-4">
                @include('livewire.addons.manage.logs')
            </dock:tab.panel>
        </dock:modal>
    </dock:tab.group>

    {{-- Cancel the running operation (docs/diseno/patrones.md#operación-en-curso, point 8). --}}
    <dock:confirm-modal
        wire:model="confirmingCancel"
        :title="__('Cancel the running operation of :name?', ['name' => $model->name])"
        :description="__('Dockyard stops “:operation” wherever it is. What it already did stays as it is: there may be containers running or half created. Afterwards you can start or stop :name again.', ['operation' => $operation->labelText(__('the operation')), 'name' => $model->name])"
        :confirm="__('Cancel operation')"
        :cancel="__('Let it finish')"
        action="cancelOperation"
    />

    {{-- Remove. Not a confirm-modal: it holds the option to delete the data too. --}}
    <dock:modal
        wire:model="confirmingRemove"
        role="alertdialog"
        :title="__('Delete :name?', ['name' => $model->name])"
        :description="__(
            'It stops and its container, its port and its configuration are deleted. The projects that use it will no longer reach it.',
        )"
    >
        <dock:field
            :label="__('Delete the data too')"
            :description="__('Deletes the :volume volume. Without this, the volume is kept in Docker.', ['volume' => $model->volume()])"
            layout="inline"
        >
            <dock:checkbox wire:model="purge" />
        </dock:field>
        <x-slot:footer>
            <dock:button variant="ghost" autofocus x-on:click="close()">{{ __('Cancel') }}</dock:button>
            <dock:button variant="danger" icon="trash" wire:click="remove">{{ __('Delete') }}</dock:button>
        </x-slot:footer>
    </dock:modal>
</div>
