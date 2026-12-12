{{--
    One tab of a dock:tabs: a button that selects its panel. The group renders every tab
    unselected and out of the Tab order; Alpine marks the selected one. A state dot in the
    slot carries its own hidden text («, operación en curso»), which joins the tab's name.
--}}
@aware(['dockTabGroup' => null, 'dockTabClasses' => null])

@props([
    'name' => null,
    'icon' => null,
])

@php
    $name = \App\View\Components\Dock\RequiredProp::of('A tab', 'name', $name);

    if ($dockTabGroup === null || $dockTabClasses === null) {
        throw new InvalidArgumentException('A tab goes inside a tabs list, inside a tab.group: the group shows its panel.');
    }

    $name = (string) $name;
    $dockTabGroup->addTab($name);
@endphp

<button
    type="button"
    role="tab"
    {{
        $attributes
            ->merge([
                'id' => $dockTabGroup->tabId($name),
                'aria-controls' => $dockTabGroup->panelId($name),
            ])
            ->class($dockTabClasses)
    }}
    aria-selected="false"
    tabindex="-1"
    x-bind:aria-selected="isTabSelected(@js($name)) ? 'true' : 'false'"
    x-bind:tabindex="isTabSelected(@js($name)) ? 0 : -1"
    x-on:click="selectTab(@js($name))"
    data-dock-tab="{{ $name }}"
>
    @if ($icon !== null)
        <dock:icon :name="$icon" />
    @endif
    {{ $slot }}
</button>
