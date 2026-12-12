<dock:card>
    <dock:card.header title="HTTPS">
        <x-slot:actions>
            <dock:switch :checked="$project->https" wire:click="toggleHttps" :disabled="$busy" aria-label="HTTPS" />
        </x-slot:actions>
    </dock:card.header>
    <dock:card.body class="space-y-3">
        @if ($project->https && $certificate)
            <dock:detail-list>
                <dock:detail-row :label="__('Issuer')">{{ $certificate['issuer'] }}</dock:detail-row>
                <dock:detail-row :label="__('Expires')">
                    <span @class(['text-danger-ink' => $certificate['expired']])> {{ $certificateExpiry }} </span>
                </dock:detail-row>
            </dock:detail-list>
            <div class="flex flex-wrap gap-1">
                @foreach ($certificate['domains'] as $domain)
                    <dock:badge class="font-mono" wire:key="certificate-domain-{{ $domain }}">{{ $domain }}</dock:badge>
                @endforeach
            </div>
            <dock:button
                size="sm"
                icon="arrow-path"
                class="w-full"
                wire:click="regenerateCertificate"
                :disabled="$busy"
            >
                {{ __('Regenerate certificate') }}
            </dock:button>
        @elseif ($project->https)
            <dock:text size="small">
                {{ __('The certificate will be issued when the project starts. Meanwhile it is served over HTTP.') }}
            </dock:text>
            <dock:button
                size="sm"
                icon="shield-check"
                class="w-full"
                wire:click="regenerateCertificate"
                :disabled="$busy || !$dockerAvailable"
            >
                {{ __('Issue now') }}
            </dock:button>
        @else
            <dock:text size="small">
                {{ __('No redirect to HTTPS. Turn it on to issue a locally trusted certificate.') }}
            </dock:text>
        @endif
    </dock:card.body>
</dock:card>
