{{-- A button the component prepared (App\View\ActionButton): $button, in $size. --}}
<dock:button
    :size="$size"
    :variant="$button->variant"
    :icon="$button->icon"
    :href="$button->href"
    :disabled="$button->disabled"
    :attributes="$button->attributes()"
>
    {{ $button->label }}
</dock:button>
