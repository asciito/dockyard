{{--
    One step of the breadcrumbs. With `href` it links back; without it, it is the current
    view. A chevron, hidden from assistive technology, separates it from the step before.
    `class` and `style` go to the list item, the rest (wire:navigate) to the link.
--}}
@props([
    'href' => null,
])

<li {{ $attributes->only(['class', 'style'])->class('group/crumb flex min-w-0 items-center gap-1.5') }}>
    <dock:icon name="chevron-right" class="text-faint group-first/crumb:hidden" />
    @if ($href !== null)
        <dock:link variant="subtle" :href="$href" :attributes="$attributes->except(['class', 'style'])">
            {{ $slot }}
        </dock:link>
    @else
        <span aria-current="page" class="truncate text-ink">{{ $slot }}</span>
    @endif
</li>
