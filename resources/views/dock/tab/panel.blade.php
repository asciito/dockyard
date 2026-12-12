{{--
    The content of one tab, named by it. It renders hidden; Alpine shows the panel of the
    selected tab, so a Livewire render keeps the one on screen.
--}}
@aware(['dockTabGroup' => null])

@props([
    'name' => null,
])

@php
    $name = \App\View\Components\Dock\RequiredProp::of('A tab panel', 'name', $name);

    if ($dockTabGroup === null) {
        throw new InvalidArgumentException('A tab panel goes inside a tab.group: the group shows it with its tab.');
    }

    $name = (string) $name;
@endphp

<div
    {{
        $attributes->merge([
            'id' => $dockTabGroup->panelId($name),
            'aria-labelledby' => $dockTabGroup->tabId($name),
        ])->class('rounded-sm focus-visible:focus-ring')
    }}
    role="tabpanel"
    tabindex="0"
    hidden
    x-bind:hidden="! isTabSelected(@js($name))"
>
    {{ $slot }}
</div>
