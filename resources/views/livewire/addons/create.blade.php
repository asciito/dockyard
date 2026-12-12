<div>
    <dock:modal
        wire:model="creating"
        variant="flyout"
        :title="__('Add add-on')"
        :description="__('It is created with its own credentials. Projects reach it by its name on the :network network.', ['network' => $network])"
    >
        <form wire:submit="create" class="space-y-6">
            <dock:radio.group :label="__('Type')" variant="cards" wire:model.live="newType">
                @foreach ($types as $option)
                    <dock:radio
                        :value="$option->value"
                        :label="$option->label()"
                        :description="__($option->description())"
                        wire:key="type-{{ $option->value }}"
                    />
                @endforeach
            </dock:radio.group>

            <div class="grid gap-4 sm:grid-cols-2">
                <dock:field
                    :label="__('Name')"
                    :badge="__('Optional')"
                    :description="__('It is the host on the network: :host.', ['host' => $host])"
                    name="newName"
                    class="sm:col-span-2"
                >
                    <dock:input wire:model="newName" :placeholder="$suggestedName" mono />
                </dock:field>

                <dock:field :label="__('Version')" name="newVersion">
                    <dock:select wire:model="newVersion">
                        @foreach ($type->versions() as $version)
                            <option value="{{ $version }}">{{ $version }}</option>
                        @endforeach
                    </dock:select>
                </dock:field>

                <dock:field :label="$portLabel" name="newPort">
                    <dock:input wire:model="newPort" type="number" min="1" max="65535" mono />
                </dock:field>
            </div>

            {{-- A checkbox, not a switch: it only counts when the form is sent (componentes.md#switch). --}}
            <dock:field :label="__('Start when added')" layout="inline">
                <dock:checkbox wire:model="startAfterCreate" />
            </dock:field>

            <div class="flex justify-end gap-2">
                <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
                <dock:button type="submit" variant="primary" icon="plus">{{ __('Add') }}</dock:button>
            </div>
        </form>
    </dock:modal>
</div>
