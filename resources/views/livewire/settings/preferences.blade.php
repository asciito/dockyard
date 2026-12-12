<form wire:submit="save">
    <dock:card>
        <dock:card.header :title="__('Preferences')" />
        <dock:card.body class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <dock:field :label="__('HTTP port')">
                    <dock:input wire:model="httpPort" type="number" mono />
                </dock:field>
                <dock:field :label="__('HTTPS port')">
                    <dock:input wire:model="httpsPort" type="number" mono />
                </dock:field>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <dock:field
                    :label="__('Editor')"
                    :description="__('Opens the project folder and the custom configuration files.')"
                >
                    <dock:select wire:model="editor">
                        @foreach ($editors as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </dock:select>
                </dock:field>
                <dock:field :label="__('Terminal')" :description="__('Opens the project folder.')">
                    <dock:select wire:model="terminal">
                        @foreach ($terminals as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </dock:select>
                </dock:field>
                <dock:field
                    :label="__('Database client')"
                    :description="__('Opens the connection of the database add-ons.')"
                >
                    <dock:select wire:model="databaseClient">
                        @foreach ($databaseClients as $option)
                            <option value="{{ $option->value }}">{{ $option->label() }}</option>
                        @endforeach
                    </dock:select>
                </dock:field>
                <dock:field
                    :label="__('Site thumbnails')"
                    :description="__('How often a site that answers is captured again. 0 turns them off.')"
                >
                    <dock:input.group>
                        <dock:input wire:model="thumbnailInterval" type="number" min="0" max="1440" mono />
                        <dock:input.group.suffix>{{ __('min') }}</dock:input.group.suffix>
                    </dock:input.group>
                </dock:field>
            </div>

            <dock:separator />

            {{-- Checkboxes, not switches: these are saved with the button below (componentes.md#switch). --}}
            <div class="flex flex-col gap-4">
                <dock:field
                    :label="__('Open Dockyard at login')"
                    :description="__('It opens in the :tray, without a window, and starts what you marked.', ['tray' => __('menu bar')])
                        .($canOpenAtLogin ? '' : ' '.__('Only works with the installed app, not while developing it.'))"
                    layout="inline"
                >
                    <dock:checkbox wire:model="openAtLogin" :disabled="!$canOpenAtLogin" />
                </dock:field>
                <dock:separator />
                <dock:field
                    :label="__('Start the router when Dockyard opens')"
                    :description="__('Starts Caddy automatically.')"
                    layout="inline"
                >
                    <dock:checkbox wire:model="startRouterOnLaunch" />
                </dock:field>
                <dock:separator />
                <dock:field
                    :label="__('Stop all when Dockyard quits')"
                    :description="__('Quitting from the :tray stops every project, add-on and the router before the app closes. With :quit_shortcut the app closes at once and everything stops in the background. Closing the window stops nothing.', ['tray' => __('menu bar'), 'quit_shortcut' => '⌘Q'])"
                    layout="inline"
                >
                    <dock:checkbox wire:model="teardownOnQuit" />
                </dock:field>
                <dock:separator />
                <dock:field
                    :label="__('HTTPS by default')"
                    :description="__('New projects are registered with a local certificate.')"
                    layout="inline"
                >
                    <dock:checkbox wire:model="httpsByDefault" />
                </dock:field>
                <dock:separator />
                <dock:field
                    :label="__('Expose on the local network')"
                    :description="__(
                        'Other devices on your network reach the sites through the IP of this computer. Off, the sites only answer on this computer.',
                    )"
                    layout="inline"
                >
                    <dock:checkbox wire:model="exposeToNetwork" />
                </dock:field>
            </div>
        </dock:card.body>
        <dock:card.footer>
            <dock:button type="submit" variant="primary">{{ __('Save changes') }}</dock:button>
        </dock:card.footer>
    </dock:card>
</form>
