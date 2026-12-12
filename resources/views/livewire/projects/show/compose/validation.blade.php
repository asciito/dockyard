<dock:card>
    <dock:card.header :title="__('Compose validation')">
        @if ($composeFile)
            <dock:text size="small" mono class="truncate">{{ $composeFile }}</dock:text>
        @endif
    </dock:card.header>
    <dock:card.body>
        @foreach ($validation as $row)
            <dock:check-row :state="$row['state']" :title="$row['title']" :description="$row['description']" />
        @endforeach
    </dock:card.body>
    <dock:card.footer>
        <dock:button size="sm" icon="arrow-path" wire:click="relink">{{ __('Analyze again') }}</dock:button>
    </dock:card.footer>
</dock:card>
