# Components

The catalog of `<dock:…>` components of the [Design System](../glossary.md#design-system): what each one is for, its variants, sizes and states, its Blade API and what it requires for accessibility. The source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), where each component has its card with a preview in light and in dark.

This file describes the real API: if the code and this file don't match, one of the two is wrong. The colors, sizes and radii named here are the [tokens](../glossary.md#token-de-diseno) of [foundations.md](foundations.md).

How the components combine into full screens (forms, confirmations, empty states, [operations](../glossary.md#operacion)…) is in [patterns.md](patterns.md).

**Where they live.** The anonymous components are in `resources/views/dock` and the class components in `App\View\Components\Dock`; `DockServiceProvider` registers them. Their behavior in the browser (Alpine) is in `resources/js/dock`, one file per component, and their animations and the styles Tailwind does not ship (the `focus-ring` focus ring, the line numbers of code) in `resources/css/dock.css`. The colors of each tone and the height of each control size are decided in one place: `Tone` and `ControlSize`. Locally, the `/gallery` route shows every component in its states: it is the page the browser accessibility tests (`tests/Browser`) go through, in light and in dark.

## Common rules

They apply to every component; each entry only states what changes.

**Names.** Components are written as tags of the `dock` namespace: `<dock:button>`, and their parts with a dot, `<dock:card.header>`. Props with compound names go in kebab-case (`icon-trailing`). Inside they are ordinary Blade components: a precompiler turns `<dock:card.header>` into `<x-dock::card.header>`, so slots (`<x-slot:actions>`), `$attributes` and `wire:*` work as in any component. Boolean props are written bare (`<dock:button square>`) or bound (`:sticky="$pinned"`).

**Invalid values.** A prop with a value that is not in its table (`variant="dangerous"`) or a required prop that is missing or `null` throws `InvalidArgumentException` when the component renders, with a message that lists the valid values or names the missing prop ("A fieldset needs [legend]"). The same goes for pieces outside their container (a `radio` outside `radio.group`, a `tab` outside `tab.group`). That way a usage error breaks the test of the page that uses it instead of drawing something half done.

**Sizes.** Controls have three heights: `xs` (`control-xs`, 24 px), `sm` (`control-sm`, 32 px) and `md` (`control-md`, 40 px, the default). In the main window, `md` goes in forms and on the primary action; `sm`, on actions in cards, rows and headers. `xs` only exists on the button.

**Attributes.** `class` and `style` go to the root element. The other attributes (`wire:model`, `wire:click`, `name`, `type`, `x-*`…) go to the native control (the `<input>`, the `<button>`). Each entry says which control that is when the root is a wrapper (`table`, `breadcrumbs.item`, `sidebar.item`, `menubar.row`). A value that goes inside a JS expression (`wire:click`, `x-on:click`…) is written with `{{ Js::from($value) }}` in a `<dock:…>` component and with `@js($value)` in an HTML element: Blade does not compile directives inside component tags, and `{{ }}` escapes HTML but not JS. `class` is only for placing the component: margins, width, position in a grid or a flex, `hidden`. Never for changing color, typography, padding or radius: if another look is needed, it is a new variant and it is defined here first.

**Interaction states.** Every control handles them the same way:

| State | How it looks |
|---|---|
| Hover | Background `hover` (or the `*-hover` of its fill), in `duration-fast`. |
| Keyboard focus | 2 px ring in `focus` with a 2 px offset (`focus-visible`). Never removed without putting another one in its place. |
| Pressed | Same as hover. |
| Disabled | `opacity-disabled` and the default cursor. Uses the native `disabled` attribute: it stops receiving focus and responding. |
| Loading | See `button`. Only buttons have a loading state; a form shows it on its submit button. |
| Invalid | `danger` border and an associated error message (see `field`). |

**Measurements of a single component.** What only exists inside a component (the switch track, the width of a key column) is set in its entry, always on the 4 px scale. Views don't repeat it: they use the component.

**Icons inside components.** They are passed by Heroicon name (`icon="play"`) and drawn in `micro` (16 px) in the text color. They are decorative: the component's text already says the same.

**Accessibility.** Each entry names the pattern it follows. In all of them: native elements before ARIA, an accessible name on everything that can be pressed, state never conveyed by color alone, and respect for “reduce motion”. The details and how it is tested are in [accessibility.md](accessibility.md).

## Index

| Group | Components |
|---|---|
| [Text](#text) | `heading`, `text`, `link`, `separator` |
| [Icons](#icons) | `icon` |
| [Actions](#actions) | `button`, `button.group`, `lifecycle-buttons` |
| [Forms](#forms) | `field`, `label`, `description`, `error`, `fieldset`, `input`, `input.group`, `textarea`, `select`, `switch`, `checkbox`, `radio.group`, `radio` |
| [Containers](#containers) | `card`, `clickable-card`, `callout`, `badge`, `skeleton`, `detail-list`, `detail-row`, `copy-field`, `empty-state` |
| [Status and domain](#status-and-domain) | `status`, `state-dot`, `check-row`, `operation-failure`, `docker-callout`, `monogram`, `code`, `live-log` |
| [Data](#data) | `table` |
| [Navigation](#navigation) | `tab.group`, `tabs`, `tab`, `tab.panel`, `breadcrumbs`, `stepper`, `sidebar` |
| [Overlays](#overlays) | `modal`, `confirm-modal`, `tooltip`, `toast` |
| [Structure](#structure) | `app-shell`, `page-header`, `menubar-shell`, `menubar.row` |

The parts (`card.header`, `input.group.prefix`, `sidebar.item`, `menubar.section`…) are documented in the entry of their component.

---

## Text

### `heading`

Headings. It separates the **level** (the document structure) from the **size** (how it looks).

| Prop | Values | Default |
|---|---|---|
| `level` | `1` to `4` | `2` |
| `size` | `display`, `title`, `heading` | `display` if `level` is 1; `title` if it is 2; `heading` if it is 3 or 4 |

Color `ink`. A view has a single `level="1"`, in its `page-header`.

```blade
<dock:heading level="1">Projects</dock:heading>
<dock:heading level="3" size="heading">Containers</dock:heading>
```

**Accessibility:** real `<h1>`…`<h4>`; levels are not skipped within a view.

### `text`

Paragraphs and loose text.

| Prop | Values | Default |
|---|---|---|
| `size` | `body`, `small`, `caption` | `body` |
| `tone` | `muted`, `ink`, `danger`, `success`, `warning` | `muted` |
| `mono` | boolean: `code-inline` style for paths, ports, [slugs](../glossary.md#slug) and commands | `false` |
| `as` | `p`, `span`, `div` | `p` |

The status tones use their `*-ink`, never the brand. With `mono`, the size is always that of `code-inline` and `size` doesn't count.

```blade
<dock:text>Created with its own credentials.</dock:text>
<dock:text size="small" mono>~/Code/shop</dock:text>
```

### `link`

Links inside a text or on their own.

| Prop | Values | Default |
|---|---|---|
| `variant` | `default` (`accent-ink`, always underlined; the underline thickens on hover), `subtle` (`muted`, turns `ink` on hover), `inherit` (the color of the text around it, for a name that is a link: a card's title) | `default` |
| `href` | URL; without `href` it renders a `<button type="button">` (for `wire:click`) | — |
| `external` | boolean: adds the `arrow-top-right-on-square` icon and the hidden text “(opens outside Dockyard)” | `false` |

```blade
<dock:link wire:click="openSite({{ Js::from($project->slug) }})" variant="subtle" external>{{ $url }}</dock:link>
```

**Accessibility:** `<a>` if it navigates, `<button>` if it runs an action. It stands apart from the text by more than color: the underline in `default`, or in `subtle` because it stands alone and has the shape of a link. `inherit` only goes in a title, where the name already reads as the card's destination.

### `separator`

A 1 px line in `subtle`.

| Prop | Values | Default |
|---|---|---|
| `orientation` | `horizontal`, `vertical` | `horizontal` |
| `label` | text centered over the line (optional) | — |

**Accessibility:** `<hr>` when it separates sections; `aria-hidden` when it is only decoration between the elements of a row.

---

## Icons

### `icon`

Inline SVG Heroicons, from a local set with only the icons in use (no network and no third-party package at runtime).

| Prop | Values | Default |
|---|---|---|
| `name` | Heroicon name (`play`, `check-circle`…) or `loading` | — |
| `variant` | `micro` (16 px, solid), `mini` (20 px, solid), `outline` (24 px, stroke) | `micro` |
| `label` | accessible name, if the icon means something on its own | — |

The color is the text color (`currentColor`). Sizes: `icon-micro`, `icon-sm` and `icon-md`. `loading` is a spinning circle; with “reduce motion” it stays still, and it always comes with a text that says what is being done.

The SVGs are in `resources/icons/heroicons/{micro,mini,outline}` (and `loading` in `resources/icons/loading.svg`). An icon that isn't there throws an error: to use a new one, copy its SVG from Heroicons into the folder of its variant. The `<svg>` carries `data-icon` with its name.

```blade
<dock:icon name="lock-closed" />
<dock:icon name="exclamation-triangle" variant="mini" label="Warning" />
```

**Accessibility:** without `label`, `aria-hidden="true"`. With `label`, `role="img"` and `aria-label`. An icon that is the only thing inside a button carries no `label`: the name goes on the button.

---

## Actions

### `button`

Every action that is pressed.

| Prop | Values | Default |
|---|---|---|
| `variant` | `primary`, `secondary`, `ghost`, `danger`, `danger-ghost`, `menu` | `secondary` |
| `size` | `xs`, `sm`, `md` | `md` |
| `icon` | Heroicon before the text | — |
| `icon-trailing` | Heroicon after the text | — |
| `square` | boolean: icon only, width equal to height; requires `label` | `false` |
| `label` | accessible name and tooltip of a `square` button | — |
| `href` | renders an `<a>` that looks like a button | — |
| `type` | `button`, `submit` | `button` |
| `loading` | `auto` (with `wire:click` or as the `submit` of a `wire:submit`), `true`, `false` | `auto` |

| Variant | Fill | Text | When |
|---|---|---|---|
| `primary` | `accent` → `accent-hover` | `on-accent` | The primary action of the view or the modal. Only one per view. |
| `secondary` | `surface` with a `subtle` border and `shadow-xs` | `ink` | The other actions. |
| `ghost` | no fill → `hover` | `ink` | Lightweight actions: cancel, row actions, toolbars. |
| `danger` | `danger` → `danger-hover` | `on-danger` | Confirming a destructive action (in `confirm-modal`). |
| `danger-ghost` | no fill → `danger-soft` | `danger-ink` | Opening a destructive action from a list or card (“Delete”). |
| `menu` | no fill → `on-accent` at 20 % | `muted`; on a highlighted row, `on-accent` | Only row actions of the menu bar panel (`menubar.row`). Requires `square` (and therefore `label`); the size is always `xs` (24 px) and the radius `radius-sm`, whatever the `size`. They are `menuitem`s of the menu (`tabindex="-1"`: the menu moves the focus) and their focus ring is `on-accent`. |

| Size | Height | Text | Radius | Horizontal padding |
|---|---|---|---|---|
| `xs` | `control-xs` | `caption` | `radius-md` | `space-2` |
| `sm` | `control-sm` | `small` (weight 500) | `radius-lg` | `space-3` |
| `md` | `control-md` | `body` (weight 500) | `radius-lg` | `space-4` |

**Loading:** the button is disabled, keeps its width and carries `aria-busy="true"`, but its opacity doesn't drop: the text and the spinner say what is happening and must read at normal contrast. If it has an icon, the icon is replaced by `loading` and the text stays visible. If it has no icon, the spinner is centered over the text, which turns transparent (`opacity-0`, not `invisible`: that way the text is still the button's accessible name). When:

| `loading` | Shown as loading |
|---|---|
| `auto` with `wire:click` | While the request for that action runs: the button gets `wire:loading.attr="disabled"` and `wire:target` with the expression of its `wire:click`. A `wire:target` written in the view wins. |
| `auto` with `type="submit"` | While the `wire:submit` of its form runs ([Livewire](../glossary.md#livewire) already disables the button). |
| `auto` with neither | Never. |
| `true` | Always: the view says it is loading (disabled and `aria-busy`). |
| `false` | Never. |

A button with `href` never shows the loading state. `resources/js/dock/button.js` copies Livewire's state to `aria-busy`.

A `square` button shows its `label` in a tooltip (it is its only text, so it is needed on screen too); that tooltip is hidden from screen readers, which already read the `aria-label`.

```blade
<dock:button variant="primary" icon="play" wire:click="start">Start</dock:button>
<dock:button size="sm" variant="ghost" square icon="arrow-path" label="Restart" wire:click="restart" />
<dock:button variant="danger-ghost" size="sm" icon="trash" wire:click="confirmRemove({{ Js::from($id) }})">Delete</dock:button>
```

**Accessibility:** native `<button>` (or `<a>` with `href`). A `square` button carries `aria-label` and a tooltip with the same text. The minimum area is 24×24 px (`xs`). Disabled with the native `disabled`; if the reason needs explaining, it goes in text nearby, not only in a tooltip.

### `button.group`

Related buttons joined together (Restart | Stop). Only with the `secondary` variant, all of the same size. They share a border: radii only at the ends.

```blade
<dock:button.group label="Lifecycle">
    <dock:button icon="arrow-path" wire:click="restart">Restart</dock:button>
    <dock:button icon="stop" wire:click="stop">Stop</dock:button>
</dock:button.group>
```

**Accessibility:** `role="group"` with `aria-label` (the `label` prop, required). Each button stays in the tab order; the focused one moves to the front so its ring isn't hidden by its neighbor.

### `lifecycle-buttons`

Start, or restart and stop, a project, one of its services or an add-on. It unifies the lifecycle actions of the detail header, of an add-on's panel, of the cards and of the rows of the containers table.

| Prop | Values | Default |
|---|---|---|
| `state` | the state of the project or add-on: `running`, `partial`, `stopped`, `unknown` | — |
| `size` | `sm`, `md` | `md` |
| `compact` | boolean: icon buttons, for the cards and the rows of a table | `false` |
| `name` | the name of the project, service or add-on; required with `compact` | — |
| `target` | the argument of the actions (the slug or the key), when the Livewire component holds several | — |
| `disabled` | boolean, with `compact`: the buttons stay in place, disabled | `false` |
| `running` | the action in progress, with `compact`: `start`, `restart`, `stop`. Its button shows as [loading](#button) and does not change until it ends | — |

Stopped, “Start” (`primary`, `play` icon). In any other state, the `button.group` “Lifecycle” with “Restart” (`arrow-path`) and “Stop” (`stop`). With `compact`, square `ghost` `sm` buttons named after what they do (“Start shop”, “Restart shop”, “Stop shop”). They call `start`, `restart` and `stop` on the Livewire component, with `target` as the argument if there is one.

Whether they are offered (Docker responds and there is no operation running, [operation in progress](patterns.md#operation-in-progress), point 2) is decided by the page: when not, it isn't drawn. In the rows of a table, during an operation they stay with `disabled`, so the table neither empties nor changes width, and `running` marks the button of the one in progress.

```blade
<dock:lifecycle-buttons :state="$state" />
<dock:lifecycle-buttons :state="$state" size="sm" />
<dock:lifecycle-buttons :state="$card['state']" compact :name="$project->name" :target="$project->slug" />
<dock:lifecycle-buttons :state="$container['dot']" compact :name="$service" :target="$service" :disabled="$working" running="restart" />
```

**Accessibility:** that of `button` and `button.group`. The icon buttons carry the project name in their accessible name, because in a list of cards “Start” alone doesn't say which one.

---

## Forms

All form controls share: height `control-md` (or `control-sm` with `size="sm"`), `surface` background, `strong` border, `radius-lg` radius, `body` text in `ink`, placeholder in `muted`. Read-only: `surface-sunken` background and `subtle` border. Invalid: `danger` border.

### `field`, `label`, `description`, `error`

`field` is the unit of a form: label, control, description and error, already wired to each other. The loose parts exist for the cases `field` doesn't cover.

| Prop of `field` | Values | Default |
|---|---|---|
| `label` | text of the label (`heading`); required | — |
| `description` | help below the label (`small`, `muted`) | — |
| `badge` | mark next to the label: “Optional” | — |
| `name` | key of the error in `$errors`; if there is an error, it shows it and marks the control | the control's `wire:model` (with its modifiers), or its `name` |
| `layout` | `stacked` (label on top), `inline` (control to the left of the label: checkboxes and switches) | `stacked` |

The error is drawn in `caption`, `danger-ink`, with the `x-circle` icon in front: below the control in `stacked` and below the description in `inline`. Spacing: `space-0.5` between label and description, `space-1.5` between them and the control, and between the control and the error; `space-4` between fields (set by the view). In `inline`, the control sits in a 20 px tall box to line up with the first line of the label. In `stacked`, the label with its description and the control with its error are two rows of a *subgrid*: in a grid of fields, the controls of the same row stay at the same height even if one description takes more lines than another.

The control's `id` comes from its `wire:model` (`dock-<property>`), its `x-model` or its `name`, so it doesn't change between Livewire renders; inside a Livewire component it also carries the component's id (`dock-<component>-<property>`), so two components on one page that bind the same property don't repeat ids, and checkboxes that share a binding (those of a list) add a hash of their `value` (`dock-<component>-<property>-<hash>`). If it has no binding it is random, and the view can always set its own. Those of the description and the error are `<id>-description` and `<id>-error`.

The loose parts, for when there is no `field`:

| Part | Props | What it is |
|---|---|---|
| `label` | `badge`; `for` as an attribute | `<label>` in `heading` |
| `description` | — (needs an `id` for `aria-describedby`) | `<p>` in `small`, `muted` |
| `error` | `message` | The message with its icon; with no error it draws nothing |

```blade
<dock:field label="Name" description="Used as the subdomain." badge="Optional">
    <dock:input wire:model="name" />
</dock:field>
```

**Accessibility:** `field` generates an `id` and wires `<label for>`, `aria-describedby` (description and error) and `aria-invalid="true"` if there is an error. The error carries its own `id` so the screen reader reads it on reaching the field. After submitting with errors, focus goes to the first invalid field ([patterns](patterns.md#forms-and-validation)).

### `fieldset`

Groups related fields under a title (the `legend` prop, required, in `heading`), with `space-4` between them. `radio.group` is its own `<fieldset>`.

```blade
<dock:fieldset legend="Ports">…</dock:fieldset>
```

**Accessibility:** native `<fieldset>` and `<legend>`.

### `input` and `input.group`

Single-line text field.

| Prop | Values | Default |
|---|---|---|
| `type` | `text`, `number`, `password`, `url`, `search` | `text` |
| `size` | `sm`, `md` | `md` |
| `icon` | Heroicon inside the field, on the left | — |
| `mono` | boolean: text in `code-inline` (paths, slugs, ports) | `false` |
| `readonly` | native boolean: `surface-sunken` background | `false` |

`input.group` joins a field (`input` or `select`) with fixed text prefixes or suffixes (`input.group.prefix`, `input.group.suffix`: `https://`, `.localhost`, `:`) or with a button. It has no props: the border, the focus ring and the error border belong to the group, which takes the height of its field's `size`. Prefixes and suffixes go on `surface-sunken`, `muted` text, separated from the field by a `strong` border. A `dock:button` inside the group loses its border and its shadow except for the line that separates it from the field, and the last one takes the group's rounded corner.

```blade
<dock:input.group>
    <dock:input.group.prefix>https://</dock:input.group.prefix>
    <dock:input wire:model="name" mono />
    <dock:input.group.suffix>.localhost</dock:input.group.suffix>
</dock:input.group>
```

**Secret values.** A password that can be shown is a group with the `password` field and a square `ghost` button with the `eye` icon, the name “Show <field>” and `aria-pressed`:

```blade
<dock:input.group x-data="{ shown: false }">
    <dock:input wire:model="password" type="password" x-bind:type="shown ? 'text' : 'password'" mono />
    <dock:button square variant="ghost" icon="eye" label="Show password"
        aria-pressed="false" x-bind:aria-pressed="shown" x-on:click="shown = !shown" />
</dock:input.group>
```

**Accessibility:** native `<input>`. The prefix and the suffix are part of the description (`aria-describedby`), so the screen reader says “https:// … .localhost”: the group writes a hidden summary of all of them at the end (`<id>-affixes`) and the field points to it, because the suffix is drawn after the field.

### `textarea`

Multi-line text. Props `rows` (4 by default) and `mono`; `readonly` is the native attribute, as in `input`. A single size (no `size`). It only grows vertically (`resize-y`). The initial value, if there is no `wire:model`, goes in the slot.

**Accessibility:** native `<textarea>`.

### `select`

Drop-down list with the system's native `<select>`, with the `chevron-up-down` icon on the right. Prop `placeholder` (first option, empty and disabled, in `muted` while it is selected). The options are native `<option>`s in the slot. It can go inside an `input.group`.

```blade
<dock:select wire:model.live="service" placeholder="Choose a service">
    @foreach ($services as $service)
        <option value="{{ $service }}">{{ $service }}</option>
    @endforeach
</dock:select>
```

**Accessibility:** the native `<select>` already complies: keyboard, screen reader and the system menu.

### `switch`

On or off, with immediate effect (a setting that is saved when it changes). For something confirmed later with a button, use `checkbox`.

| Part | Off | On |
|---|---|---|
| Track (36×20 px, `radius-full`) | `surface-sunken` with a `strong` border | `accent` |
| Thumb (16 px) | `surface-raised` with `shadow-xs` | `on-accent` |

The thumb slides in `duration-fast` with `ease-standard`; with “reduce motion”, it jumps.

```blade
<dock:field label="Stop everything on quit" layout="inline">
    <dock:switch wire:model.live="teardownOnQuit" />
</dock:field>
```

**Accessibility:** `<input type="checkbox" role="switch">`: the screen reader says “on” or “off”, and Space toggles it. The label comes from `field`.

### `checkbox`

A 16 px box, `radius-sm`, `strong` border; checked, `accent` background with the `check` icon in `on-accent`. It supports the indeterminate state (`indeterminate`).

**Accessibility:** native `<input type="checkbox">`.

### `radio.group` and `radio`

Choosing one option among several.

| Prop of `radio.group` | Values | Default |
|---|---|---|
| `label` | title of the group (`legend`); required | — |
| `variant` | `default`, `segmented`, `cards` | `default` |
| `size` | `sm`, `md` (only counts in `segmented`) | `md` |

The group's `wire:model` (or `x-model`) and `name` pass to each radio; the other attributes stay on the `<fieldset>`. Without `name`, the name comes from the `wire:model`.

| Prop of `radio` | Use |
|---|---|
| `value` | value of the option; required |
| `label` | text of the option; required |
| `description` | second line (`default` and `cards`) |
| `icon` | Heroicon (`segmented` and `cards`) |
| `lang` | language of the label when it isn't the interface's (`en` on “English”); it goes on the text that names the radio |

| Variant | Look | When |
|---|---|---|
| `default` | 16 px circle with a `strong` border; selected, `accent` ring with a dot. Vertical list, `space-3` between options. | A few options with a description. |
| `segmented` | Joined buttons on `surface-sunken`; the selected one, on `surface` with `shadow-xs` and `ink` text. Like the macOS segmented control. | Two to four short options: appearance (light, dark, system), filters. |
| `cards` | Cards with a `subtle` border in a grid (two columns from `sm`); the selected one, 2 px `accent` border (border and ring) and `accent-soft` background. | Choosing a type with its description (type of [add-on](../glossary.md#complemento)). |

In `segmented`, only the screen reader hears the legend: the control goes in bars and headers, where the context is already visible. In the other two variants it is visible.

```blade
<dock:radio.group label="Appearance" variant="segmented" wire:model.live="appearance">
    <dock:radio value="light" icon="sun" label="Light" />
    <dock:radio value="dark" icon="moon" label="Dark" />
    <dock:radio value="system" icon="computer-desktop" label="System" />
</dock:radio.group>
```

**Accessibility:** `<fieldset>` with `<legend>` and native `<input type="radio">`s with the same `name`: the arrows move the selection and Tab enters and leaves the group. The selected option isn't told apart by color alone: its fill changes (dot, surface or thicker border).

---

## Containers

### `card`

Groups related content on `surface`, with a `subtle` border and `radius-xl` radius.

| Prop | Values | Default |
|---|---|---|
| `density` | `normal` (`space-6` padding), `compact` (`space-5` padding) | `normal` |

| Part | Content |
|---|---|
| `card.header` | Props `title` (heading in `title` size), `level` (2 by default) and `description` (`small`, `muted`); the default slot goes below the description and the `actions` slot, on the right. |
| `card.body` | The content. If it is a table or a list with dividers, `flush` removes the side padding. |
| `card.footer` | `subtle` top border, `surface-sunken` background and actions aligned to the right. |

The parts read the `density` of their card (`@aware`): it isn't repeated on them.

```blade
<dock:card>
    <dock:card.header title="Containers" description="Compose project: shop">
        <x-slot:actions>
            <dock:button size="sm" icon="arrow-path" wire:click="refresh">Refresh</dock:button>
        </x-slot:actions>
    </dock:card.header>
    <dock:card.body>…</dock:card.body>
</dock:card>
```

**Accessibility:** `<section>` with `aria-labelledby` pointing to the title of its header. A card without `card.header` has no name. A header without `title` doesn't name the card, which stays unnamed: a card's header carries a `title`.

### `clickable-card`

A whole card that is pressed: an option in a catalog or a screenshot that opens the site. `subtle` border, `radius-lg` radius, `surface` background and `space-3` padding; on hover, `hover` background.

| Prop | Values | Default |
|---|---|---|
| `href` | URL; without `href` it renders a `<button type="button">` (for `wire:click`) | — |
| `flush` | boolean: no padding and on `surface-sunken`, for a picture that fills the card | `false` |

```blade
<dock:clickable-card wire:click="choose({{ Js::from($type->value) }})" class="flex items-center gap-3">…</dock:clickable-card>
```

**Accessibility:** `<a>` if it navigates, `<button>` if it runs an action, with the `focus-ring` focus ring. Its content is its accessible name: if it is a picture, the picture carries `alt`, or the card, `title`. It holds no other controls.

### `callout`

A notice inside the page: something to know or to do.

| Prop | Values | Default |
|---|---|---|
| `variant` | `info`, `success`, `warning`, `danger` | `info` |
| `heading` | title of the notice (`heading`) | — |
| `icon` | Heroicon; by default, the variant's | `information-circle`, `check-circle`, `exclamation-triangle`, `x-circle` |
| `live` | `polite`, `assertive` or nothing | nothing |

`*-soft` background, `*-ink` text, icon in `icon-sm` in the brand color (`info`, `success`…), `radius-lg` radius, `space-4` padding. An `actions` slot below the text, with `sm` buttons.

```blade
<dock:callout variant="danger" heading="The last operation failed">
    {{ $message }}
    <x-slot:actions>
        <dock:button size="sm" wire:click="$set('tab', 'activity')">View log</dock:button>
    </x-slot:actions>
</dock:callout>
```

**Accessibility:** the icon and the title say the kind of notice, not just the color. A notice present when the page loads carries no role. One that appears in response to something carries `live`: `polite` (`role="status"`) in general, `assertive` (`role="alert"`) only if it blocks what the user was trying to do.

### `badge`

A short status or category label.

| Prop | Values | Default |
|---|---|---|
| `tone` | `neutral`, `accent`, `success`, `warning`, `danger`, `info` | `neutral` |
| `size` | `sm` (20 px tall), `md` (24 px tall) | `sm` |
| `icon` | Heroicon or `loading` | — |
| `dot` | boolean: `dot-sm` dot in the brand color of the tone | `false` |

`*-soft` background and `*-ink` text (in `neutral`, `surface-sunken` and `muted`), `caption` text with weight 500, `radius-full`, `space-2` horizontal padding.

```blade
<dock:badge tone="warning" dot>Partial</dock:badge>
```

**Accessibility:** always with text; the dot and the color come along.

### `skeleton`

A gray placeholder that takes the place of something loading (the [thumbnail](../glossary.md#miniatura) of a [project](../glossary.md#proyecto)). `surface-sunken` background, `radius-lg` radius and a shimmer that passes in 1.5 s; with “reduce motion”, no shimmer. It has no props: the view sets the size with `class` (width and aspect ratio of the content it awaits).

**Accessibility:** `aria-hidden="true"`; the container that waits carries `aria-busy="true"`.

### `detail-list` and `detail-row`

Key–value pairs: ports, paths, credentials.

| Prop | Use |
|---|---|
| `columns` (`detail-list`) | `1` (default) or `2`: two pairs per row from a list width of 400 px, for short pairs (the credentials of an add-on) |
| `label` | the key (`small`, `muted`) |
| `mono` | the value in `code-inline` |
| `copy` | text copied by a square `xs` `ghost` button (`clipboard-document`) at the end of the row; to its left “Copied” (`caption`, `success-ink`) appears for 1.5 s |

Rows separated by `subtle` with `space-3` vertical padding, key on the left (160 px) and value on the right; below a list width of 640 px (container query), the key goes on top. Long values break at any character.

**In two columns** (`columns="2"`) the key always goes above the value, the columns are separated by `space-6` and the lines separate rows, not pairs. If the number of pairs is odd, the last one takes the whole row. Below a list width of 400 px it goes back to one column.

**Secret values.** A password or a URL with credentials is shown as “••••••••” (with the hidden text “Hidden” for screen readers) next to a square `xs` `ghost` button with the `eye` icon, the name “Show <key>” and `aria-pressed`, which shows the value. `copy` always carries the real value. It is the same pattern as the password in an `input.group`:

```blade
<dock:detail-row label="Password" mono :copy="$password">
    <span x-data="{ shown: false }" class="inline-flex items-center gap-2">
        <span x-show="shown" x-cloak>{{ $password }}</span>
        <span x-show="!shown"><span aria-hidden="true">••••••••</span><span class="sr-only">Hidden</span></span>
        <dock:button size="xs" variant="ghost" square icon="eye" label="Show password"
            aria-pressed="false" x-bind:aria-pressed="shown" x-on:click="shown = !shown" />
    </span>
</dock:detail-row>
```

```blade
<dock:detail-list>
    <dock:detail-row label="Folder" mono :copy="$path">{{ $maskedPath }}</dock:detail-row>
    <dock:detail-row label="Port" mono>8080</dock:detail-row>
</dock:detail-list>
```

```blade
<dock:detail-list columns="2">
    <dock:detail-row label="Host" mono copy="mysql">mysql</dock:detail-row>
    <dock:detail-row label="Port" mono copy="3306">3306</dock:detail-row>
    <dock:detail-row label="Database" mono copy="dockyard">dockyard</dock:detail-row>
</dock:detail-list>
```

**Accessibility:** `<dl>`, `<dt>` and `<dd>`. The copy button is named “Copy <key>”, and the change to “Copied” is announced in an `aria-live="polite"` region.

### `copy-field`

A long value to take somewhere else, in a narrow column: the public address of a shared project. It does not break into several lines, as it would in a `detail-row`.

| Prop | Use |
|---|---|
| `label` | what the value is (`small`, `muted`), above the field; required |
| `value` | the real value, which is shown and copied |
| slot | an action on the value, at the end of the `label`'s line: an “Open” `link` |

A single size: a read-only `control-sm` field, `surface-sunken` with a `subtle` border and `radius-lg` radius, with the value in `code-inline` cut with “…” and, inside the field, a square `xs` `ghost` button (`clipboard-document`, `muted`) that turns into `check` (`success-ink`) for 1.5 s on copying. Focusing the field selects the whole value.

```blade
<dock:copy-field label="Address" :value="$url">
    <dock:link external wire:click="open" aria-label="Open shop in the browser">Open</dock:link>
</dock:copy-field>
```

**Accessibility:** native `<label>` and `<input readonly>`. The button is called “Copy <label>”, and the change to “Copied” is announced in an `aria-live="polite"` region. The focus ring belongs to the whole field.

### `empty-state`

What shows when a list has nothing yet.

| Prop | Use |
|---|---|
| `icon` | Heroicon in `outline` (`icon-md`), `muted` color |
| `title` | what is missing (“No projects yet”), in `title` |
| `description` | what to do, in `body`, `muted` |

Default slot: the action (a `primary` button). Centered, with `space-12` vertical padding, inside a `card` or directly in the view.

```blade
<dock:empty-state icon="squares-2x2" title="No projects yet" description="Add a folder with its docker-compose.yml.">
    <dock:button variant="primary" icon="plus" wire:click="$set('adding', true)">Add project</dock:button>
</dock:empty-state>
```

**Accessibility:** the title is a heading of whatever level fits in the view (`level` prop, 2 by default).

---

## Status and domain

Components specific to Dockyard. All of them read the [status map](foundations.md#status-map): no other place decides which color a state gets.

### `status`

The state of a project or add-on as a badge.

| Prop | Values |
|---|---|
| `state` | `running`, `partial`, `stopped`, `unknown`, `failed` |
| `operation` | label of the running operation (“Starting”), or nothing |

With `operation`, the operation wins: an `accent` badge with the `loading` icon and the text “<operation>…”. The operation can name a service or a database (“Restarting queue”), so it is cut with “…” when it does not fit and carries the whole text in `title`; in a row, next to the name, the view gives it a maximum width (`max-w-2/3` on the cards). Otherwise, the badge from the map, with its dot and its word (“Running”, “Partially running”, “Stopped”, “Docker unavailable”, “Failed”).

```blade
<dock:status :state="$state" :operation="$operationLabel" />
```

**Accessibility:** the word says the state. It is not a live region: changes from [polling](../glossary.md#sondeo-periodico) are not announced one by one (see [operation in progress](patterns.md#operation-in-progress)).

### `state-dot`

The state dot alone, for dense rows (menu bar, container lists).

| Prop | Values | Default |
|---|---|---|
| `state` | as in `status`, plus `busy` | — |
| `size` | `sm` (`dot-sm`), `md` (`dot-md`), `lg` (`dot-lg`) | `md` |
| `ping` | boolean: a ripple around the dot when it becomes active (only the [router](../glossary.md#router)) | `false` |
| `label` | name of the dot when there is no text beside it (“Router: running”) | — |

`busy` pulses (opacity from 1 to 0.4 in 1.5 s) while the operation lasts; `ping` sends out three 1 s ripples when the state is `running` and the dot stays still. With “reduce motion”, both stay still. The dot carries `data-state` with its state.

**Warnings that are not a state.** A warning next to something that is neither a project nor an add-on (the Compose tab when the compose file has problems) uses `state="partial"`, which has the warning color, with a `label` that says what is going on: `<dock:state-dot state="partial" size="sm" label=", the compose file has problems" />`. So does the row of a container that neither runs nor is stopped: “Keeps restarting”, “Paused”. There is no “warning” state of its own: the status map is for projects and add-ons.

**Accessibility:** always next to a text that says the state, and then it is decorative (`aria-hidden`). If there is none (collapsed sidebar), it gets a `label`: it carries `role="img"` with that `aria-label`. The dot brings no tooltip: if one is needed, whoever uses it wraps it in a [`tooltip`](#tooltip) with the same text (the router status in the collapsed sidebar).

### `check-row`

A system check: Docker, router, CA, DNS, the `dockyard` command. Used by Settings and the [first-run assistant](../glossary.md#asistente). The [environment checks](../glossary.md#comprobacion-de-entorno) choose their `state` like this: passes, `ok`; warning, `warning`; fails, `error`. Those that don't apply to the mode aren't drawn.

| Prop | Values |
|---|---|
| `state` | `ok` (`check-circle`, `success`), `warning` (`exclamation-triangle`, `warning`), `error` (`x-circle`, `danger`), `missing` (`x-circle`, `neutral`), `checking` (`loading`, `busy`) |
| `title` | what is checked (`heading`) |
| `description` | the result or the reason (`small`, `muted`) |

`mini` icon (`icon-sm`) on the left, text in the middle, actions (slot) on the right with `sm` buttons; below 640 px the actions drop below the text. Rows with `space-3` vertical padding and a `subtle` divider (the first one without it). `state` and `title` are required. The title is text in `heading`, not a heading element.

```blade
<dock:check-row state="warning" title="Local certificate authority" description="Created, but macOS does not trust it yet.">
    <dock:button size="sm" wire:click="trust">Trust</dock:button>
</dock:check-row>
```

**Accessibility:** the icon carries a `label` with the state (“Passed”, “Warning”, “Error”, “Missing”, “Checking”), because the title doesn't say it.

### `operation-failure`

Why the last operation failed, or the warning it ended with ([operation in progress](patterns.md#operation-in-progress), points 5 and 6). It unifies the failure notices of a project's detail, of an add-on's panel and of Settings, and the “Failed: …” line of the cards.

| Prop | Values | Default |
|---|---|---|
| `message` | the failure's sentence and, if Dockyard recognises the cause, what to do (`notice()`); never a command's output, which stays in the log; required | — |
| `variant` | `danger` (failed), `warning` (ended with a warning) | `danger` |
| `compact` | boolean: one line, for the cards | `false` |
| `live` | as in `callout` | nothing |

- **Normal:** a `callout` of the variant with the title “The last operation failed” or “The last operation ended with a warning” and the whole message, selectable and with its line breaks. The `actions` slot passes to the `callout`'s (“View log”, “Open Settings”).
- **`compact`:** `small` `text` in the variant's tone, on one line that gets cut: “Failed: …” or “Warning: …” with the first 60 characters, and the whole message in a `tooltip`.
- **“View log”:** every `operation-failure` carries it in `actions` (or, in `compact`, next to it), because the command's output is only in the log.

The home folder is shown as `~` ([`PathMask`](../architecture/interface.md)), in both forms.

```blade
<dock:operation-failure :message="$operation->message">
    <x-slot:actions>
        <dock:button size="sm" wire:click="$set('tab', 'activity')">View log</dock:button>
    </x-slot:actions>
</dock:operation-failure>

<dock:operation-failure variant="warning" compact :message="$operation->warning" />
```

**Accessibility:** that of `callout`; the title says it is a failure or a warning, not just the color. In `compact`, the word “Failed” or “Warning” says it, and the `tooltip` can be reached with the keyboard.

### `docker-callout`

The notice that Docker isn't responding, at the top of the views that need it (Projects, a project's view, Add-ons) ([general error](patterns.md#empty-loading-and-error-states)).

| Prop | Use | Default |
|---|---|---|
| `machine` | boolean: Dockyard uses its own machine ([managed mode](../glossary.md#modos-del-entorno)) | `false` |
| `starting` | boolean: the machine is starting; with `machine` | `false` |
| `recovering` | boolean: Dockyard is starting it on its own after a crash ([if the machine stops](patterns.md#if-the-machine-stops)); with `machine` | `false` |
| `failure` | the reason it couldn't be started; with `machine` | nothing |

Without `machine`: a `warning` `callout` “Docker is not responding” with “Start Docker Desktop, OrbStack or Colima. Dockyard will try again automatically.”.

With `machine`, depending on the case:

| Case | Title | Text | Actions |
|---|---|---|---|
| Stopped | “The Dockyard machine is not responding” | “Start it to use your projects and add-ons.” | “Start” (`sm`, `primary`, `play`) |
| `starting` | Same | Same | “Starting…”, in the loading state |
| `recovering` | “The Dockyard machine stopped” | “Dockyard is starting it again.” | “Starting…”, in the loading state |
| `failure` | “The Dockyard machine is not responding” | The reason, without the command's output, selectable | “Retry” (`sm`, `primary`, `arrow-path`) and “View log” (`sm`), which leads to [container runtime](patterns.md#container-runtime) in Settings |

“Start” and “Retry” call `startMachine` on the Livewire component.

```blade
@unless ($dockerAvailable)
    <dock:docker-callout />
@endunless

@unless ($dockerAvailable)
    <dock:docker-callout :machine="$managedRuntime" :starting="$machineStarting" :recovering="$recovering" :failure="$failure" />
@endunless
```

**Accessibility:** that of `callout`. It is not a live region: it is there from the moment the view loads, and when Docker comes back it disappears without being announced. The change to `failure` is announced (`live` `polite`): it changes what the user can do.

### `monogram`

The initials of a framework or an add-on on its brand color. It unifies `stack-badge`, `addon-badge` and the handmade monogram of the add form.

| Prop | Values | Default |
|---|---|---|
| `color` | brand color (hexadecimal from `ProjectDetector` or `AddonType`); required unless `neutral` | — |
| `initials` | one to three letters; required | — |
| `label` | name of the framework or add-on; required | — |
| `size` | `sm` (`monogram-sm`, `radius-md`), `md` (`monogram-md`, `radius-lg`), `lg` (`monogram-lg`, `radius-xl`) | `md` |
| `decorative` | boolean: the name is already written beside it | `false` |
| `neutral` | boolean: a neutral grey instead of a brand color, for what has none yet (a project or add-on being added) | `false` |

Flat color and `micro` text: white if it reaches 4.5:1; if not, the light theme's `ink` on light colors, and on the rest the background darkens in oklch until white reaches it ([brand colors](foundations.md#brand-colors-monograms)). PHP does that calculation (`App\View\BrandColor`), not the view. A 1 px inner ring in black at 10 % and `shadow-xs`.

```blade
<dock:monogram :color="$stack->color" :initials="$stack->initials()" :label="$stack->label()" size="lg" />
```

**Accessibility:** `role="img"` with `aria-label` = `label`, unless the name is already written beside it (`decorative`: then `aria-hidden`).

### `code`

A code or log block, highlighted locally (`App\View\Highlighting\CodeHighlighter`: [Phiki](../glossary.md#phiki) for YAML, shell and the Caddyfile, with the nginx grammar; `LogHighlighter` for logs; its own one for the `.env`), with a top bar and a copy button. Nothing leaves the computer: the code may carry secrets.

| Prop | Use | Default |
|---|---|---|
| `code` | the text; required | — |
| `language` | `yaml`, `dotenv`, `caddyfile`, `log`, `shell`, `text` | `text` |
| `label` | text of the top bar (`micro`, uppercase, `muted`) | the language's: “YAML”, “.env”, “Caddyfile”, “Log”, “Shell”, “Text” |
| `copy` | boolean: an `xs` `ghost` “Copy” button in the bar | `true` |
| `max-height` | maximum height before scrolling: `sm` (256 px), `md` (320 px), `lg` (480 px, logs that fill the tab) | no limit |
| `scroll-to-end` | boolean: starts at the bottom (logs) | `false` |

The `tools` slot puts more controls in the top bar, before “Copy” (used by [`live-log`](#live-log)).

`surface-sunken` background, `subtle` border, `radius-lg` radius, `code` text with `space-4` padding. The highlighting colors are tokens (`var(--color-…)`), so they follow the appearance; how they are assigned is in [foundations](foundations.md#code-blocks). YAML, the Caddyfile and shell number their lines. What is shown goes through `PathMask` (the user's folder shows as `~`) and has its tabs as spaces, 4 columns each: the line number takes the start of the line, so a leading tab would indent less than the next ones. Copying takes the original text, with its tabs, without line numbers or trailing line breaks, and the button shows `check` and “Copied” for 1.5 s, only if the clipboard accepted the text. The text to copy is read from the block itself, so the page carries the code only once; the original only goes separately when `PathMask` or the tabs changed something.

**Accessibility:** the `<pre>` is a named region (`role="region"`, `aria-label` = `label`) and carries `tabindex="0"` only while it scrolls, so it can be traversed with the keyboard. “Copied” is announced with `aria-live="polite"`. A log carries `lang="en"` on its `<code>`, because it is in English.

### `live-log`

The output of an [operation](../glossary.md#operacion) while it runs: the assistant's installation, the Dockyard machine in Settings, the Activity tab. Also a log that never ends, like the containers' one (`live` state). It follows the end as it arrives, can be paused and copied, and announces the end.

| Prop | Use | Default |
|---|---|---|
| `log` | the end of the log, as `Operations::log()` reads it (from the end of the file: never whole); required | — |
| `status` | `running`, `live`, `succeeded`, `failed`, `cancelled` | `running` |
| `label` | name of the region | “Log” |
| `max-height` | as in `code` | `md` |

```
┌ LOG ──────────────────────── ◌ In progress   [Pause] [Copy] ┐
│ ==> Installing colima                                       │
│ ==> Pouring colima--0.10.3.arm64_sequoia.bottle.tar.gz      │
│ 🍺  /opt/homebrew/Cellar/colima/0.10.3: 12 files            │
└─────────────────────────────────────────────────────────────┘
```

- **Body:** a `code` `language="log"` with its bar, its highlighting and its “Copy”, plus two pieces in the bar: a `badge` with the state (`accent` with `loading` “In progress”, `success` “Finished”, `danger` “Failed”, `neutral` “Cancelled”) and, while it runs, “Pause” (`xs` `ghost`), which turns into “Follow” while paused.
- **Following the end:** every time new text arrives (the Livewire component that holds it polls), it scrolls to the end. “Pause” stops scrolling: the text keeps arriving, but the view doesn't jump. Scrolling up by hand also pauses; going back to the very bottom, or “Follow”, resumes and scrolls down.
- **When it finishes** “Pause” disappears: nothing else arrives.
- **Live (`live`):** a log that never ends (the [container logs](patterns.md#container-logs)). The `badge` is `accent` with the `signal` icon, “Live”, and while paused it turns `neutral` “Paused”; “Pause” doesn't disappear and there is no end to announce. Each switch between following and pausing is signaled with the `dock-live-log-follow` event (`{ following }`), so the component that holds it stops reading while paused and the text doesn't move.
- **Empty:** while the operation hasn't written anything, instead of the block, a strip with the same background, “Waiting for the output…” (in `live`, “No logs yet.”) in `small` `text` and the `badge`.
- It doesn't read files: the view passes it the text. That way Activity, Settings and the assistant reuse it with their own operations.

```blade
<dock:live-log :log="$log" :status="$status" />
```

**Accessibility:** the block is the `code`'s region (`role="region"`, with the `label`). The incoming text isn't announced line by line: it would be noise. A `polite` `status` region, empty while it runs, announces the end only once: “The operation finished.”, “The operation failed.” or “The operation was cancelled.”. “Pause” is a normal button whose text, and with it its name, says what it will do (“Pause” or “Follow”). Scrolling to the end isn't animated.

---

## Data

### `table`

Data tables: containers, ports, variables.

| Part | Props |
|---|---|
| `table` | `label` (required: accessible name, used as a hidden `<caption>`). `class` and `style` go to the container that scrolls; the rest, to the `<table>` |
| `table.columns` and `table.column` | `align` (`start`, `end`) |
| `table.rows` and `table.row` | — |
| `table.cell` | `align` (`start`, `end`: tabular numbers), `variant` (`default`: `muted` text; `strong`: `ink` text and weight 500, the cell that names the row) |

Headers in `caption` with weight 500 and `muted`, without wrapping; cells in `body`; rows separated by `subtle`, `space-3` padding. The first and last cells have no side padding, to line up with the surrounding content; in a `card.body flush` they take the card's. There is no padding above the headers or below the last row either: the table starts and ends where its content does, and in a card the top and bottom margins are the card's. The container that scrolls clips what leaves it, so it reaches 4 px past the table, without moving it, to show the whole focus ring of a button at the edge or in the last row; the view adds nothing. Figures are aligned to the right (`align="end"`). Rows don't change background on hover: they are not clickable.

```blade
<dock:table label="Containers">
    <dock:table.columns>
        <dock:table.column>Service</dock:table.column>
        <dock:table.column align="end">Ports</dock:table.column>
    </dock:table.columns>
    <dock:table.rows>…</dock:table.rows>
</dock:table>
```

**Accessibility:** native `<table>` with `<caption>`, `<thead>`, `<th scope="col">`. A clickable row has a real link or button in its first cell; the `<tr>` is not made clickable through JavaScript alone. At small widths the table scrolls horizontally inside its container; only while it scrolls is the container a named region with `tabindex="0"`, so as not to add a tab stop to tables that fit. In a `card.body flush`, the first and last cells take the card's padding.

---

## Navigation

### `tabs`

Tabs inside a view (a project's detail, an add-on's panel).

| Part | Props |
|---|---|
| `tab.group` | `wire:model` (or `x-model`) with the name of the active tab. It wraps the list and all the panels, wherever they are in the view (the tabs in the `page-header` or in a `flyout`'s header, the panels below). If the value names no tab, the first one shows |
| `tabs` | `variant` (`default`: a line under the active one; `segmented`: like the segmented `radio.group`, for side panels); `size` (`sm`, `md`); `label` (optional, accessible name of the list) |
| `tab` | `name` (required and unique in the group), `icon`, a slot with the text and, if needed, a `state-dot` or a `badge` |
| `tab.panel` | `name` (required). It is drawn hidden and Alpine shows the active tab's, so a Livewire render doesn't change the panel on screen |

In `default`: `muted` text, the active one in `ink` with a 2 px `accent` line below; hover in `ink`. In both variants, if they don't fit, they scroll horizontally inside the list, which clips what leaves it: that is why the focus ring goes inside the tab (`focus-ring-inset`). `segmented` has the height of the size, with no room for a scroll bar, so it shows none.

```blade
<dock:tab.group wire:model.live="tab">
    <dock:tabs>
        <dock:tab name="overview" icon="squares-2x2">Overview</dock:tab>
        <dock:tab name="activity" icon="clock">Activity <dock:state-dot state="busy" size="sm" label=", operation in progress" /></dock:tab>
    </dock:tabs>
    <dock:tab.panel name="overview">…</dock:tab.panel>
</dock:tab.group>
```

In a `flyout`, with the tabs in the fixed header and the panels in the scrolling body, switching tabs takes the body back to the top.

**Usage:** the group is an Alpine scope that wraps the whole view: its internal names start with `tab` (`selectedTab`, `isTabSelected`…), so the view doesn't use Alpine variables with those names. With `x-model`, the variable can't be called `selectedTab`. The ids of tabs and panels come from the group's `id` or, without one, from its binding (`wire:model`, `x-model` or `name`) like those of the controls, and don't change between Livewire renders (focus stays on the tab).

**Accessibility:** the WAI-ARIA tabs pattern: `role="tablist"`, `tab` with `aria-selected` and `aria-controls`, `tabpanel` with `aria-labelledby`. Roving focus: only the active tab is in the tab order; ← and → switch tabs (automatic activation), Home and End go to the ends, and the list scrolls until the whole tab is in view. A dot inside a tab carries hidden text (“, operation in progress”).

### `breadcrumbs`

The path to the current view (Projects › shop). `chevron-right` separator in `faint`; the earlier ones are `subtle` links; the last one, `ink` text.

```blade
<dock:breadcrumbs>
    <dock:breadcrumbs.item :href="route('projects.index')">Projects</dock:breadcrumbs.item>
    <dock:breadcrumbs.item>{{ $project->name }}</dock:breadcrumbs.item>
</dock:breadcrumbs>
```

**Accessibility:** `<nav aria-label="Ruta">` with an ordered list; the last one carries `aria-current="page"`; the separators, `aria-hidden`.

### `stepper`

The progress of a step-by-step flow: where the user is, what they did and what's left. Today the [first-run assistant](patterns.md#step-by-step-assistant) uses it.

| Prop | Use | Default |
|---|---|---|
| `steps` | list of steps, each with `key`, `label` and `state`: `current`, `completed`, `skipped` or `pending`; required | — |
| `action` | Livewire method that a done or skipped step calls, with its `key` (`revisit('docker')`); without it, the steps aren't buttons | — |
| `label` | name of the navigation | “Progress” |
| `sticky` | stays in view while the page scrolls | `false` |

```
From lg (column beside the step)        Below lg (above the step)

STEP 2 OF 4              (caption)      Step 2 of 4 · Resources      See all 4 steps
(✓)─ Docker                             ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 │   Done                               (thin bar, one piece per step)
┌───────────────────────┐
│(2) Resources          │
│    Current step       │
└───────────────────────┘
(3)  Install
 │   Pending
(4)  Checks
     Pending
```

- **List** (from `lg`): “Step n of N” in `caption` `muted` `text`; below, an ordered list with a circle per step joined to the next by a `strong` line. The circle carries the number, or `check` if it is done. Next to it, the name (`small` `ink` `text`, `font-medium`) and its state in `caption` `muted` `text`: “Current step”, “Done”, “Skipped” or “Pending”.
- **Circle states:** `current` in `accent` with `on-accent` text; `completed` in `accent-soft` with `check` in `accent-ink`; `skipped` with a dashed `strong` border and `muted` text; `pending` with a `strong` border on `surface`. The current step also sits on a `surface-raised` surface with a `subtle` border and `radius-lg`: it is never told apart by color alone.
- **Compact** (below `lg`): a single line in `small` `text`, “Step n of N · ” and the name of the current step in `ink`, with the link “See all N steps” on the right (“Hide the steps” when open), which expands the same list. Below, a thin bar (4 px, `radius-full`) with one piece per step: `accent` for the done ones and the current one, `accent-soft` for the skipped ones, `strong` for the pending ones. It is decorative (`aria-hidden`): the information is in the text. It takes little height on purpose: it goes above the step.
- **Fixed** (`sticky`): below `lg`, stuck at the top of the window, as wide as its column (not the window), on `canvas` and with a `subtle` bottom border; from `lg`, in its column, `space-8` from the top of the window. The step scrolls underneath; the progress is always visible.
- **Going back to a step:** with `action`, the done or skipped steps are buttons that call the action; the current and pending ones aren't. Going back never undoes anything: the flow only changes step.
- **With no current step** (everything done), the caption says “Everything is ready”.

```blade
<dock:stepper :steps="$steps" action="revisit" />
```

**Accessibility:** `nav` with the `label`, and an `ol`: the order is part of the meaning. The current step carries `aria-current="step"`. The number in the circle and the compact bar are decorative; the state is read as text. “See all N steps” is a button with `aria-expanded` and `aria-controls` pointing to the list.

### `sidebar`

The main window's sidebar: logo, navigation and router status.

| Part | Props |
|---|---|
| `sidebar` | `collapsible`; goes in the `sidebar` slot of `app-shell`. Its content leaves `space-3` at the top; the floating button sits level with the brand |
| `sidebar.brand` | `href` (required; small whale 28 px wide, centered over the navigation icons, + “Dockyard” in `heading`, separated by `space-1` so that it starts where the text of the sections does; collapsed, only the whale). `class` and `style` go to the row, the rest (`wire:navigate`) to the link |
| `sidebar.nav` | `label` (required: name of the `<nav>`) |
| `sidebar.item` | `href` and `icon` (required), `current`; `class` and `style` go to the `<li>`, the rest (`wire:navigate`) to the link |
| `sidebar.spacer` | — |

`canvas` background, `subtle` right border, `sidebar-width` width; collapsed, `sidebar-collapsed-width` with icons only. It runs from the top to the bottom of the window, below the system title bar, collapsed or not. Item: height `control-sm`, radius `radius-lg`, `mini` icon and `body` text; hover `hover`; the current one, `accent-soft` background and `accent-ink` text. Below `lg` it is hidden and opens over the content (`z-sidebar`, with a `backdrop` background), down to the bottom. Opened that way, it marks the `<body>` with `data-dock-sidebar-open` and the page behind it does not scroll; when it closes, the page is where it was.

**Floating button:** a `control-xs` circle, `surface-raised` background, `subtle` border, `shadow-md`, a `micro` icon in `muted` (in `ink` with a `hover` hover) and the focus ring. The sidebar puts it itself, centered on its right edge and `space-4` from the top, level with the brand (collapsed, it sits right beside the whale without covering it), and it goes with it: fixed below `lg` and `sticky` from `lg`, so it never scrolls away. It sits above the view's sticky header (`z-sidebar`). From `lg`, with `collapsible`, “Collapse sidebar” (`chevron-left`) or “Expand sidebar” (`chevron-right`), depending on its state; without `collapsible`, there is no button from `lg`. Below `lg`, with the sidebar closed, it stays in the top left corner of the window (`space-2` from the edge) with `chevron-right` and opens it; open, it goes back to its edge with `chevron-left` and closes it. Below `lg` the view's header (`page-header`) leaves `space-12` on the left so the button doesn't cover its content; the rest passes underneath when scrolling.

**Usage:** it collapses and expands from its floating button. Collapsed or not is saved per computer (`dockyard.sidebar.collapsed` in local storage) and marked on `<html>` before painting (`data-dock-sidebar-collapsed`), so the window doesn't draw it twice. What depends on it (the parts of the sidebar, what goes at its bottom, like the router status, and its floating button) adapts with the `lg:sidebar-collapsed:` variant (and `lg:not-sidebar-collapsed:`), which only counts if the window has a `collapsible` sidebar; `lg:not-sidebar-collapsible:` hides what is useless without it.

**Accessibility:** the sidebar is an `<aside aria-label="Sidebar">`, so the brand and what goes at the bottom (the router status) sit inside a landmark; the sections go in a named `<nav>` and a list, and the current item carries `aria-current="page"`. Collapsed, each item keeps its text for screen readers (hidden from view) and shows it in a tooltip. Collapsing and expanding are two floating buttons, “Collapse sidebar” and “Expand sidebar”, each with its `aria-expanded`; pressing one moves the focus to the other. Below `lg` they are “Open sidebar”, in the corner, and “Close sidebar”, on its edge, with their `aria-expanded`; they go inside the sidebar, so with it open the closing one stays within keyboard reach, and closing it gives the focus back to the opening one. Opened over the content on small screens, it behaves like a modal (focus inside, Escape closes). All of them carry a tooltip.

---

## Overlays

### `modal`

A window over the view: confirmations, short forms and side panels.

| Prop | Values | Default |
|---|---|---|
| `wire:model` or `x-model` | boolean that opens and closes | — |
| `variant` | `dialog` (centered, width `panel-sm`), `flyout` (side panel on the right, width `panel-md`, full height with a `space-2` margin), `cover` (the whole window on `canvas`, centered content of width `panel-sm`; only for the [launch layer](patterns.md#startup)) | `dialog` |
| `size` | width of `dialog`: `sm` (`panel-sm`) or `md` (`panel-md`, for content that doesn't fit in `sm`, like two `radio` `cards` side by side) | `sm` |
| `title` | title (`title`) | — |
| `description` | text below the title | — |

`surface-raised` background, `radius-xl` radius, `shadow-lg`, `space-6` padding. As a `<dialog>` opened with `showModal()`, it goes in the browser's top layer, above everything, with the `backdrop` background in its `::backdrop`: it doesn't use `z-index` layers. It enters with a fade and an 8 px shift (upward in `dialog`, from the right in `flyout`; `duration-slow`, `ease-standard`); it leaves with `ease-exit`. With “reduce motion”, only the fade; `cover` only fades, without radius or shadow, and covers the whole content of the window, below the system title bar: it never closes with Escape nor has a close button. While a modal is open the page behind it does not scroll, and the modal's scroll does not pass to the page at its ends; when it closes, the page is where it was. A `footer` slot with the actions aligned to the right: the primary one at the far right. In `flyout`, the header (title and tabs) stays fixed at the top and only the body scrolls. The title is an `h2` in `title` size; the close button (square `ghost` `sm`, “Close”) goes at the top right.

**Accessibility:** native `<dialog>` opened with `showModal()`: focus trapped, Escape closes and the rest of the page goes inert. On opening, focus goes to the element with `autofocus`, if there is one; if not, to the first control (not counting the close button), and if there are no controls, to the title. On closing, it returns to what opened it. `aria-labelledby` = title, `aria-describedby` = description. With `variant="cover"`, Escape doesn't close and there is no close button: only for what can't be abandoned halfway.

**Usage:** what goes inside the modal closes it with `x-on:click="close()"` (for example, “Cancel”). Confirmations that need an option or a value are built with `modal` (see [`confirm-modal`](#confirm-modal) and the [“Confirming with a value”](patterns.md#confirming-with-a-value) pattern). The `header` slot goes below the title, in the fixed header (a `flyout`'s tabs). With `x-model`, the view's variable can't be called `isOpen`, which is the modal's internal state. The ids of the title and the description come from the modal's `id` or, without one, from its `wire:model` (or `x-model`) like those of the controls, so they don't change between renders; Livewire doesn't touch the attributes of the `<dialog>` (`wire:ignore.self`).

### `confirm-modal`

A `dialog`-type `modal` already assembled to confirm an action (see [pattern](patterns.md#confirming-destructive-actions)).

| Prop | Use | Default |
|---|---|---|
| `title` | the question: “Delete shop?”; required | — |
| `description` | what will happen and what can't be undone | — |
| `confirm` | text of the button: the verb of the action (“Delete”); required | — |
| `cancel` | text of the cancel button | “Cancel” |
| `variant` | `danger` (`danger` button), `default` (`primary` button) | `danger` |
| `action` | Livewire call it runs on confirming, with its arguments if any (`unlink('shop')`); required | — |

```blade
<dock:confirm-modal wire:model="confirmingUnlink" title="Remove shop from Dockyard?"
    description="Its containers are stopped and its site and certificate are deleted. The folder is not touched."
    confirm="Remove" action="unlink" />
```

The attributes (`wire:model`) go to the `modal`, and the modal follows that property: the action closes it by setting it to `false` when it ends well. If it fails, or reports the failure and leaves it `true`, it stays open.

If the action itself is cancelling something, `cancel` changes so there aren't two “Cancel”s: “Let it finish” when [cancelling an operation](patterns.md#operation-in-progress).

**Accessibility:** that of `modal`, with `role="alertdialog"`. The initial focus goes to “Cancel” (`autofocus`), not to the destructive action. The confirm button shows the loading state while `action` runs.

**Confirming with options or with a value.** `confirm-modal` doesn't accept content. A confirmation that needs an option (deleting an add-on and “Delete the data too”) or a value ([changing a project's domain](patterns.md#confirming-with-a-value), with the focus on the field) is built with `modal` the same way `confirm-modal` builds it: `role="alertdialog"`, the option in the body, and in the `footer` “Cancel” (`ghost`, `autofocus`, `x-on:click="close()"`) and the action button (`danger`):

```blade
<dock:modal wire:model="confirmingRemove" role="alertdialog" title="Delete mysql?" description="…">
    <dock:field label="Delete the data too" layout="inline">
        <dock:checkbox wire:model="purge" />
    </dock:field>
    <x-slot:footer>
        <dock:button variant="ghost" autofocus x-on:click="close()">Cancel</dock:button>
        <dock:button variant="danger" icon="trash" wire:click="remove">Delete</dock:button>
    </x-slot:footer>
</dock:modal>
```

### `tooltip`

Brief text that explains a control on hover or on focus.

| Prop | Values | Default |
|---|---|---|
| `content` | the text; required | — |
| `position` | `top`, `right`, `bottom`, `left` | `top` |

`surface-raised` background with `ink` text (in light, `ink` with `canvas` text so it stands out on white), `caption` text, `radius-md` radius, `shadow-md`, maximum width `tooltip-max-width`. It is a manual *popover*, so it goes in the browser's top layer, above cards, scrolling areas and open modals. It appears after 500 ms of hover or instantly with keyboard focus; it disappears on leaving (with 100 ms of grace to move the pointer onto the bubble), on losing focus, on pressing or with Escape. If it doesn't fit on its side, it moves to the opposite one. The tooltip wraps its element in a `<span>`; `class` goes to that wrapper.

```blade
<dock:tooltip content="Answered 200 at 10:42">
    <dock:badge tone="success" icon="signal">Site reachable</dock:badge>
</dock:tooltip>
```

**Accessibility:** `role="tooltip"` linked with `aria-describedby` to the first element of the slot, which must be able to receive focus; if it can't (a badge), the wrapper takes `tabindex="0"` and the description. This is decided on the server, because Livewire would erase attributes set from JavaScript. Escape closes the tooltip first; a second Escape reaches the surrounding modal. It never carries information that is only there: what is essential is written on the page. It meets [WCAG](../glossary.md#wcag) 1.4.13: it can be dismissed with Escape, the pointer can move over it without it disappearing, and it doesn't go away on its own.

### `toast`

A temporary notice of the result of something the user did, or of a failure of the app itself ([notifications](patterns.md#notifications)). It is fired from a Livewire component with `InteractsWithDesktop::notify(string $text, string $variant = 'success', ?string $heading = null, ?int $duration = null)`, which builds an `App\View\Toast` and dispatches the `dock-toast` event. The text goes through `PathMask`. A `variant` value that doesn't exist throws an error.

| Field | Values |
|---|---|
| `variant` | `success`, `warning`, `danger`, `info` |
| `heading` | optional |
| `text` | the message |
| `duration` | ms; `0` = doesn't close on its own. By default, 5000; in `danger`, 0 |
| `key` | optional: a toast with the same `key` replaces the one shown, in its place, instead of stacking. The window's script also closes it by its `key` (when Dockyard answers again) |

At the bottom right, stacked (three at most; the oldest one goes), 320 px wide (`w-80`), in the top layer. The region is written once in the layout (`<dock:toast />`), survives `wire:navigate` and shows above an open modal. `surface-raised` background, `subtle` border, `radius-lg` radius, `shadow-md`, `mini` icon in the brand color, an `xs` `ghost` close button. It enters sliding 16 px from the right (`duration-base`, `ease-standard`) and leaves with a fade (`duration-fast`, `ease-exit`); with “reduce motion”, only the fade. The close button is named “Close notification”.

```php
$this->notify('Started shop.');                                    // success
$this->notify('Could not start shop.', variant: 'danger');
```

**Accessibility:** a fixed container, a named region (“Notifications”, `role="region"`) so that the [toasts](../glossary.md#toast) sit in a landmark, with `aria-live="polite"` (and another `assertive` one for `danger`) that exists from the moment the page loads, so the screen reader announces each toast (“<title>. <text>”; the same message repeated is announced again). The timer pauses with the pointer over it or with the focus inside (WCAG 2.2.1). The toast doesn't receive focus or steal it.

---

## Structure

### `app-shell`

The skeleton of the main window: sidebar, content and the toast region, below the system title bar. See the [main window pattern](patterns.md#main-window).

| Slot or prop | Use |
|---|---|
| `sidebar` | the sidebar: a `dock:sidebar` with its parts. Without it, the view takes the whole width ([recovering the registry database](patterns.md#recovering-the-registry-database)) |
| `title` | title of the window, which the system title bar shows (“shop · Dockyard”) |
| default slot | the view |

It paints the window in `canvas`. The title bar is the system's: macOS draws it and drags it, and the page has no drag zones. The sidebar brings its own floating button (see [`sidebar`](#sidebar)). The content has a maximum width `content-max-width`, centered, with `space-6` padding (`space-8` from `lg`). It applies the appearance (light, dark, system) before painting, without flicker. It is the whole document (`<html>`, `<head>` with the styles and `<body>`), and the page scrolls as a document. A component that needs to reload the whole window (changing the language) fires the `dock-reload` event: the window reloads and returns to the same scroll position.

```blade
{{-- layouts/app.blade.php --}}
<dock:app-shell :title="$title ?? null">
    <x-slot:sidebar>
        <dock:sidebar collapsible>
            <dock:sidebar.brand :href="route('projects.index')" wire:navigate />
            <dock:sidebar.nav label="Sections">
                <dock:sidebar.item :href="route('projects.index')" icon="squares-2x2" :current="request()->routeIs('projects.*')" wire:navigate>Projects</dock:sidebar.item>
            </dock:sidebar.nav>
            <dock:sidebar.spacer />
            <livewire:router-status />
        </dock:sidebar>
    </x-slot:sidebar>
    {{ $slot }}
</dock:app-shell>
```

**Appearance:** it is saved per computer in local storage, shared by both windows, which follow each other when it changes; with “system” they follow the system. `@dockAppearance` in the `<head>` sets it (also in the menu bar page) and views change it with the Alpine store `$store.appearance.mode` (`light`, `dark`, `system`):

```blade
<dock:radio.group label="Appearance" variant="segmented" size="sm" x-model="$store.appearance.mode">…</dock:radio.group>
```

**Accessibility:** `<html lang="es">`; the sidebar is an `<aside>` with its `<nav>`s inside and the view goes in `<main id="dock-main">`; a hidden “Skip to content” link that appears on focus. The sidebar's buttons are described in [`sidebar`](#sidebar).

### `page-header`

The header of a view: path, title, status and actions; optionally fixed with its tabs.

| Prop or slot | Use |
|---|---|
| `title` | the view's `h1`; required |
| `breadcrumbs` (slot) | `dock:breadcrumbs`, above the title |
| `leading` (slot) | before the title: an `lg` `monogram` |
| `meta` (slot) | next to the title: status badges |
| `description` (slot) | below: URL, framework, version |
| `actions` (slot) | on the right, with `md` buttons |
| `tabs` (slot) | `dock:tabs`, at the bottom of the header |
| `sticky` | boolean: stays fixed when scrolling |

With `sticky`, it stays fixed at the top of the window and when it detaches it gains a `canvas` background, a `subtle` bottom border and `shadow-xs` (`z-header`); `resources/js/dock/page-header.js` detects it and marks it with `data-stuck`. If the actions leave no room for the title (the smallest window at 200 %), they move to a line of their own under it. The component reaches the edges of `app-shell`'s padding on its own: views don't copy that padding with negative margins. Below `lg`, in a window with a sidebar, it leaves `space-12` on the left for the sidebar's floating button. It goes first in the view and leaves `space-6` below. The `h1` carries `tabindex="-1"`: when changing views without reloading (`wire:navigate`), `resources/js/dock/shell.js` moves the focus to it ([accessibility](accessibility.md#focus)).

```blade
<dock:page-header :title="$project->name" sticky>
    <x-slot:breadcrumbs>…</x-slot:breadcrumbs>
    <x-slot:leading><dock:monogram … size="lg" /></x-slot:leading>
    <x-slot:meta><dock:status :state="$state" /></x-slot:meta>
    <x-slot:description>https://shop.localhost · Laravel 12</x-slot:description>
    <x-slot:actions>…</x-slot:actions>
    <x-slot:tabs><dock:tabs>…</dock:tabs></x-slot:tabs>
</dock:page-header>
```

**Accessibility:** `<header>` inside `<main>`; the title is the only `h1`.

### `menubar-shell` and `menubar.row`

The menu bar panel: a list of compact rows that imitates a macOS menu (the compact density of [foundations](foundations.md#densities)). See the [pattern](patterns.md#menu-bar-panel).

| Part | Props |
|---|---|
| `menubar-shell` | — (width `menu-width`, `space-1.5` padding). It is the root of the panel's Livewire component and passes its height to `fit(height)`, which sends it to [NativePHP](../glossary.md#nativephp). It is the `role="menu"` (“Dockyard”) |
| `menubar.section` | `title` (required, `micro`, `muted`; unique in the panel, because the id that names the group comes from it). It is a `role="group"` |
| `menubar.separator` | — (`subtle` line with a `space-2.5` margin on the sides and `space-1` above and below) |
| `menubar.notice` | No props: `menubar-shell` places it and it shows the `danger` and `warning` toasts sent in the panel (not `success` or `info`). It goes above the list: `warning-soft` or `danger-soft` background, `small` text in the `*-ink` tone, the variant's `mini` icon, radius `radius-menu`, padding `space-2.5`, and an `xs` `ghost` close button “Close notification”, like the toast's (a `menu` one would be an item of the menu). One at a time; the new one replaces the previous. It is a `role="alert"` and sits outside the `role="menu"`, so roving focus skips it; the close button is reached with Tab |
| `menubar.row` | `state` (a `state-dot` in front), `meta` (`muted` text: after “·” if there is a `state`, on the right if not), `disabled`; an `actions` slot with `menu` buttons that appear when the row is highlighted. `class`, `style` and `wire:key` go to the row, the rest (`wire:click`) to its button |

Row: height `menu-row`, `small` text, `space-2.5` padding, `radius-menu` radius. Highlighted (hover or focus): `accent` background and `on-accent` text; `meta` and actions turn `on-accent`, without transparency (at 80 % it would drop to 4:1). Row actions: 24 px (`control-xs`), `radius-sm` radius, hidden until the row is highlighted (but always present for the keyboard).

```blade
<dock:menubar-shell>
    <dock:menubar.section title="Projects">
        <dock:menubar.row state="running" wire:click="openSite('shop')">
            shop
            <x-slot:actions>
                <dock:button variant="menu" square icon="stop" label="Stop shop" wire:click="toggle('shop')" />
            </x-slot:actions>
        </dock:menubar.row>
    </dock:menubar.section>
    <dock:menubar.separator />
    <dock:menubar.row meta="stops everything" wire:click="quit">Quit</dock:menubar.row>
</dock:menubar-shell>
```

**Accessibility:** `role="menu"` with a `menuitem` per row (and per action); the menu is a single tab stop (roving focus). ↑ and ↓ move the highlight between rows, skipping the disabled ones; Home and End go to the ends, Return activates, → enters the row's actions and ← goes back. The highlight follows the focus and the pointer. The actions are visible with focus, not only with the pointer. The state dot carries hidden text with the state (“shop, Running”); on a highlighted row it carries an `on-accent` ring so it shows on the accent.
