<dock:card>
    <dock:card.header :title="__('Project')" />
    <dock:card.body class="space-y-3">
        <dock:detail-list>
            <dock:detail-row :label="__('Compose')">
                <span class="font-mono text-code-inline">{{ $composeFile }}</span>
                @if ($generated)
                    <span class="text-muted">{{ __('(generated)') }}</span>
                @endif
            </dock:detail-row>
            <dock:detail-row :label="__('Detected by')" mono>{{ $evidence }}</dock:detail-row>
            <dock:detail-row :label="__('Added')">
                {{ $project->created_at?->diffForHumans() ?? '—' }}
            </dock:detail-row>
        </dock:detail-list>
        <div class="flex flex-wrap gap-2">
            <dock:tooltip :content="__('Show in :file_manager', ['file_manager' => 'Finder'])">
                <dock:button
                    size="sm"
                    icon="folder"
                    wire:click="revealProject"
                    >{{ __(':file_manager', ['file_manager' => 'Finder']) }}</dock:button
                >
            </dock:tooltip>
            <dock:tooltip :content="__('Open in the editor')">
                <dock:button size="sm" icon="code-bracket" wire:click="openInEditor">{{ __('Editor') }}</dock:button>
            </dock:tooltip>
            <dock:tooltip :content="__('Open a terminal in the folder')">
                <dock:button size="sm" icon="command-line" wire:click="openTerminal">{{ __('Terminal') }}</dock:button>
            </dock:tooltip>
        </div>
    </dock:card.body>
</dock:card>
