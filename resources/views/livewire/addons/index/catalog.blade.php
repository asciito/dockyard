{{-- No add-ons yet: the catalog, each type opening the dialog with it chosen. --}}
<dock:card>
    <dock:card.body>
        <dock:empty-state
            icon="circle-stack"
            :title="__('No add-ons yet')"
            :description="__('Each one has its own credentials and port. You can add several of the same type.')"
            class="pb-6"
        />
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($types as $type)
                <dock:clickable-card
                    wire:click="$dispatchTo('addons.create', {{ Js::from($openCreate) }}, { type: {{ Js::from($type->value) }} })"
                    wire:key="catalog-{{ $type->value }}"
                    class="flex items-center gap-3"
                >
                    <dock:monogram
                        :color="$type->color()"
                        :initials="$type->initials()"
                        :label="$type->label()"
                        decorative
                    />
                    <span class="min-w-0">
                        <span class="block text-heading text-ink">{{ $type->label() }}</span>
                        <span class="block truncate text-small text-muted">{{ __($type->description()) }}</span>
                    </span>
                </dock:clickable-card>
            @endforeach
        </div>
    </dock:card.body>
</dock:card>
