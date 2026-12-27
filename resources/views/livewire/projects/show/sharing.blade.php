<div>
    @include('livewire.partials.poll', ['pollKey' => 'sharing'])

    <dock:card>
        <dock:card.header
            :title="__('Share on the internet')"
            :description="$share
                ? __('Anyone with the address can open it until you stop sharing it.')
                : __('Gives the project a public address, to show it to someone or open it on a phone.')"
        />
        <dock:card.body class="space-y-3">
            @if ($share)
                @foreach ($addresses as $address)
                    <dock:copy-field
                        :label="$address['label']"
                        :value="$address['url']"
                        wire:key="share-address-{{ $address['host'] }}"
                    >
                        <dock:link
                            external
                            :aria-label="__('Open :name in the browser', ['name' => $address['site']])"
                            wire:click="openShare({{ Js::from($address['host']) }})"
                            >{{ __('Open') }}</dock:link
                        >
                    </dock:copy-field>
                @endforeach
                <dock:detail-list>
                    <dock:detail-row :label="__('Services')">{{ implode(', ', $share->services) }}</dock:detail-row>
                    <dock:detail-row :label="__('Tunnel')">{{ $share->provider->label() }}</dock:detail-row>
                </dock:detail-list>
                <dock:button size="sm" icon="stop" class="w-full" wire:click="stopSharing" :disabled="$busy">
                    {{ __('Stop sharing') }}
                </dock:button>
            @elseif ($tunnels === [])
                <dock:text size="small">
                    {{ __('Sharing needs a tunnel: Cloudflare Tunnel, ngrok or both. Choose what to install in the assistant.') }}
                </dock:text>
                <dock:button size="sm" class="w-full" :href="route('onboarding', ['step' => 'sharing'])" wire:navigate>
                    {{ __('Choose a tunnel…') }}
                </dock:button>
            @else
                <dock:button size="sm" icon="signal" class="w-full" wire:click="choose" :disabled="$busy || !$running">
                    {{ __('Share…') }}
                </dock:button>
                @unless ($running)
                    <dock:text size="small">{{ __('Start the project to share it.') }}</dock:text>
                @endunless
            @endif
        </dock:card.body>
    </dock:card>

    {{-- Choose what to share. Not a confirm-modal: it holds the services and the tunnel. --}}
    <dock:modal
        wire:model="choosing"
        size="md"
        :title="__('Share :name on the internet?', ['name' => $project->name])"
        :description="__(
            'The chosen services answer at one public address. Databases and queues need no sharing: the services reach them inside Docker.',
        )"
    >
        <form wire:submit="share" class="space-y-6">
            <dock:fieldset :legend="__('Services to share')">
                @foreach ($shareable as $service)
                    <dock:field
                        :label="$service['name']"
                        :description="$service['description']"
                        layout="inline"
                        wire:key="share-service-{{ $service['name'] }}"
                    >
                        @if ($service['web'])
                            <dock:checkbox checked disabled />
                        @else
                            <dock:checkbox wire:model="services" :value="$service['name']" />
                        @endif
                    </dock:field>
                @endforeach
                @error('services')
                    <dock:text size="small" tone="danger" role="alert">{{ $message }}</dock:text>
                @enderror
            </dock:fieldset>

            @if (count($tunnels) > 1)
                <dock:radio.group :label="__('Tunnel')" variant="cards" wire:model.live="provider">
                    @foreach ($tunnels as $tunnel)
                        <dock:radio
                            :value="$tunnel['value']"
                            :icon="$tunnel['icon']"
                            :label="$tunnel['name']"
                            :description="$tunnel['description']"
                            wire:key="share-tunnel-{{ $tunnel['value'] }}"
                        />
                    @endforeach
                </dock:radio.group>
            @endif

            @if ($asksToken)
                <dock:field
                    :label="__('Authtoken of your ngrok account')"
                    :description="__('It is kept on this Mac, in a file only you can read.')"
                    name="token"
                >
                    <div class="flex gap-2">
                        <dock:input type="password" wire:model="token" mono autocomplete="off" />
                        <dock:button icon="arrow-top-right-on-square" wire:click="openTokenPage">
                            {{ __('Get it') }}
                        </dock:button>
                    </div>
                </dock:field>
            @endif

            <div class="space-y-2">
                <dock:text size="small">
                    {{ __('Optional: settings of :tunnel only for this project, in :path.', ['tunnel' => $tunnelName, 'path' => $customPath]) }}
                </dock:text>
                <dock:button size="sm" icon="code-bracket" wire:click="editTunnel">
                    {{ __('Open in the editor') }}
                </dock:button>
            </div>

            <dock:callout variant="warning">
                {{ __('Anyone with the address can open the project, and see its errors in detail. Stop sharing it when you finish.') }}
            </dock:callout>

            <div class="flex justify-end gap-2">
                <dock:button variant="ghost" x-on:click="close()">{{ __('Cancel') }}</dock:button>
                <dock:button type="submit" variant="primary" icon="signal">{{ __('Share') }}</dock:button>
            </div>
        </form>
    </dock:modal>
</div>
