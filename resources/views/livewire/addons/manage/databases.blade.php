<div>
    @include('livewire.partials.poll', ['pollKey' => 'addon-databases'])

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex-1">
            <dock:heading :level="3">{{ __('Databases') }}</dock:heading>
            <dock:text size="small">
                {{ __('The initial one is only deleted with the data of the whole add-on.') }}
            </dock:text>
        </div>
        <dock:button size="sm" icon="plus" wire:click="startCreating" :disabled="$blocker !== null">
            {{ __('Create database') }}
        </dock:button>
    </div>

    @if ($blocker !== null)
        <dock:text size="small" class="mt-2">{{ $blocker }}</dock:text>
    @endif

    <dock:table :label="__('Databases of :name', ['name' => $model->name])" class="-mx-1 mt-3 -mb-1 p-1">
        <dock:table.columns>
            <dock:table.column>{{ __('Database') }}</dock:table.column>
            <dock:table.column>{{ __('User') }}</dock:table.column>
            <dock:table.column align="end"><span class="sr-only">{{ __('Actions') }}</span></dock:table.column>
        </dock:table.columns>
        <dock:table.rows>
            @foreach ($databases as $database)
                <dock:table.row wire:key="database-{{ $database->name }}">
                    <dock:table.cell variant="strong">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono break-all">{{ $database->name }}</span>
                            @if ($database->isInitial())
                                <dock:badge>{{ __('Initial') }}</dock:badge>
                            @endif
                        </div>
                    </dock:table.cell>
                    <dock:table.cell class="font-mono break-all">{{ $database->username }}</dock:table.cell>
                    <dock:table.cell align="end">
                        <div class="flex justify-end gap-1">
                            <dock:button
                                size="sm"
                                variant="ghost"
                                square
                                icon="key"
                                :label="__('Connection of :name', ['name' => $database->name])"
                                wire:click="showConnection({{ Js::from($database->name) }})"
                            />
                            @if ($client !== null)
                                <dock:button
                                    size="sm"
                                    variant="ghost"
                                    square
                                    icon="table-cells"
                                    :label="__('Open the database :name in :client', ['name' => $database->name, 'client' => $client])"
                                    wire:click="$dispatchTo('addons.open-in-client', {{ Js::from($openInClient) }}, { key: {{ Js::from($model->key) }}, database: {{ Js::from($database->name) }} })"
                                    :disabled="!$running"
                                />
                            @endif
                            @if (! $database->isInitial())
                                <dock:button
                                    size="sm"
                                    variant="danger-ghost"
                                    square
                                    icon="trash"
                                    :label="__('Delete :name', ['name' => $database->name])"
                                    wire:click="confirmRemove({{ Js::from($database->name) }})"
                                    :disabled="$blocker !== null"
                                />
                            @endif
                        </div>
                    </dock:table.cell>
                </dock:table.row>
            @endforeach
        </dock:table.rows>
    </dock:table>

    @if ($administrator !== null)
        <dock:separator class="my-6" />

        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1">
                <dock:heading :level="3">{{ __('Administrator') }}</dock:heading>
                <dock:text size="small">
                    @if ($administratorIsAddonUser)
                        {{ __('In :type it is the user of the add-on, :user: it has every right on every database. Its password is the one in Connection.', ['type' => $model->type->label(), 'user' => $administrator->username]) }}
                    @else
                        {{ __('It has every right on every database. Use it to manage the server, not to connect an app.') }}
                    @endif
                </dock:text>
            </div>
            @if (! $administratorIsAddonUser && $client !== null)
                <dock:button
                    size="sm"
                    icon="table-cells"
                    :aria-label="__('Open in :client as the administrator', ['client' => $client])"
                    wire:click="$dispatchTo('addons.open-in-client', {{ Js::from($openInClient) }}, { key: {{ Js::from($model->key) }}, administrator: true })"
                    :disabled="!$running"
                >
                    {{ __('Open in :client', ['client' => $client]) }}
                </dock:button>
            @endif
        </div>

        @if (! $administratorIsAddonUser)
            <div class="mt-2">
                @include('livewire.addons.manage.details', [
                    'details' => [
                        ['label' => __('User'), 'value' => $administrator->username, 'secret' => false],
                        ['label' => __('Password'), 'value' => $administrator->password, 'secret' => true],
                        ['label' => __('Connection URL from your Mac'), 'value' => $administratorUrl, 'secret' => true],
                    ],
                ])
            </div>
        @endif
    @endif

    <dock:modal
        wire:model="creating"
        :title="__('Create a database in :name', ['name' => $model->name])"
        :description="__('Its user gets every right on it.')"
    >
        <form wire:submit="create" class="space-y-4">
            <dock:field
                :label="__('Name')"
                :description="__('Letters, digits and underscores. For example, my_shop.')"
                name="newDatabase"
            >
                <dock:input wire:model="newDatabase" mono />
            </dock:field>
            <dock:field
                :label="__('User')"
                :badge="__('Optional')"
                :description="__(
                    'Leave it empty to use the one of the add-on. A new one gets a generated password, which you will see in its connection.',
                )"
                name="newUsername"
            >
                <dock:input wire:model="newUsername" :placeholder="$model->credentials['username']" mono />
            </dock:field>

            @if ($blocker !== null)
                <dock:callout variant="warning">{{ $blocker }}</dock:callout>
            @endif

            <div class="flex justify-end gap-2">
                <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
                <dock:button type="submit" variant="primary" :disabled="$blocker !== null">
                    {{ __('Create') }}
                </dock:button>
            </div>
        </form>
    </dock:modal>

    {{-- The credentials are drawn only while asked for, by the Connection section itself. --}}
    <dock:modal
        wire:model="showingConnection"
        size="md"
        :title="__('Connection of :name', ['name' => $selected ?? ''])"
    >
        @if ($showingConnection && $selectedDatabase !== null)
            <livewire:addons.manage.connection
                :addon="$model->key"
                :busy="$busy"
                :database="$selectedDatabase->name"
                :key="'database-connection-'.$selectedDatabase->name"
            />
        @endif
    </dock:modal>

    <dock:confirm-modal
        wire:model="confirmingRemove"
        :title="__('Delete the database :name?', ['name' => $selected ?? ''])"
        :description="$removeDescription"
        :confirm="__('Delete')"
        action="remove"
    />
</div>
