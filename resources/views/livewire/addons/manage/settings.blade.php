<div>
    @include('livewire.partials.poll', ['pollKey' => 'addon-settings'])

    {{-- A switch, apart from the form: it is saved at once, not with its button (patrones.md#iniciar-al-abrir-dockyard). --}}
    <dock:field
        :label="__('Start when Dockyard opens')"
        :description="__('It starts when Dockyard opens, before the marked projects.')"
        layout="inline"
    >
        <dock:switch :checked="$model->start_on_launch" wire:click="toggleStartOnLaunch" />
    </dock:field>

    <dock:separator class="my-6" />

    <form wire:submit="save" class="space-y-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <dock:field :label="__('Name (host on the network)')" name="editName" class="sm:col-span-2">
                <dock:input wire:model="editName" mono />
            </dock:field>

            <dock:field
                :label="__('Version')"
                :description="__('Changes the Docker image. It applies on restart and keeps the data.').' '.__($model->type->versionHint())"
                name="editVersion"
                class="sm:col-span-2"
            >
                <dock:select wire:model="editVersion">
                    @foreach ($versions as $version)
                        <option value="{{ $version }}">{{ $version }}</option>
                    @endforeach
                </dock:select>
            </dock:field>

            @foreach ($ports as $role => $label)
                <dock:field :label="$label" name="editPorts.{{ $role }}">
                    <dock:input wire:model="editPorts.{{ $role }}" type="number" min="1" max="65535" mono />
                </dock:field>
            @endforeach

            @foreach ($credentials as $field => $label)
                <dock:field :label="$label" name="editCredentials.{{ $field }}">
                    @if ($model->type->isSecret($field))
                        <dock:input.group x-data="{ shown: false }">
                            <dock:input
                                wire:model="editCredentials.{{ $field }}"
                                type="password"
                                x-bind:type="shown ? 'text' : 'password'"
                                mono
                            />
                            <dock:button
                                square
                                variant="ghost"
                                icon="eye"
                                :label="__('Show :field', ['field' => $label])"
                                aria-pressed="false"
                                x-bind:aria-pressed="shown"
                                x-on:click="shown = !shown"
                            />
                        </dock:input.group>
                    @else
                        <dock:input wire:model="editCredentials.{{ $field }}" mono />
                    @endif
                </dock:field>
            @endforeach
        </div>

        @if ($model->type->isDatabase())
            <dock:callout>
                {{ __('The database creates the user and the password only when it starts with empty data. If it already has data, changing the credentials here does not change them inside: use “Reset data” or change them with SQL.') }}
            </dock:callout>
        @endif

        <div class="flex justify-end">
            <dock:button type="submit" variant="primary">
                {{ $stopped ? __('Save') : __('Save and restart') }}
            </dock:button>
        </div>
    </form>

    <dock:separator class="my-6" />

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <dock:heading :level="3">{{ __('Reset data') }}</dock:heading>
            <dock:text size="small"> {{ $resetDescription }} </dock:text>
        </div>
        <dock:button size="sm" wire:click="$set('confirmingReset', true)" :disabled="!$canReset">
            {{ __('Reset data') }}
        </dock:button>
    </div>

    <dock:confirm-modal
        wire:model="confirmingReset"
        :title="__('Reset the data of :name?', ['name' => $model->name])"
        :description="__('The :volume volume is deleted with all its data and the add-on starts again empty. It cannot be undone.', ['volume' => $model->volume()])"
        :confirm="__('Reset data')"
        action="resetData"
    />
</div>
