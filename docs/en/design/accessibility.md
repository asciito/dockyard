# Accessibility

What Dockyard's interface requires for accessibility and how it is checked. The target is **[WCAG](../glossary.md#wcag) 2.2 level AA** in everything the user sees: the interface is always accessible. The source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)), section “Accessibility”.

The components, the screens and the [setup assistant](../glossary.md#asistente) meet them. Each entry in [components.md](components.md) states the pattern it follows; here are the common rules, what does not belong to a single component, and the tests.

## Scope

| Surface | Applies | Notes |
|---|---|---|
| Main window | This whole document | |
| Menu bar panel | This whole document | Has its own keyboard rules (see [below](#menu-bar-panel)). |
| [Router](../glossary.md#router) error pages | Contrast, structure, language and motion | Served by [Caddy](../glossary.md#caddy) outside the app: they use neither the components nor [Livewire](../glossary.md#livewire). |
| System dialogs and notifications | No | Drawn by macOS. Dockyard only writes their texts ([content.md](content.md)). |
| `dockyard` CLI | One rule only | The output does not depend on color: each status is written with its word. Without a terminal there are no ANSI colors. |

The app runs in [Electron](../glossary.md#electron): Chromium exposes the accessibility tree to VoiceOver. That is why the rules are the web's, and the tests are done with each system's screen readers.

## Principles

1. **Native before ARIA.** `<button>`, `<a>`, `<dialog>`, `<input>`, `<select>`, `<table>`, `<fieldset>`. ARIA is only used when there is no native element (tabs, menu, switch).
2. **Accessibility is part of the component.** A view that uses the `<dock:…>` components without loose classes inherits almost everything. What is left in the view (texts, order, names) is reviewed with the list in [how it is tested](#how-it-is-tested).
3. **Status never by color alone.** It comes from the [design principles](foundations.md#principles) and is repeated here because it is the easiest mistake to make in Dockyard, which shows statuses everywhere.

## Keyboard

- **Everything can be done with the keyboard** (2.1.1), without getting trapped anywhere (2.1.2). Modals keep the focus on purpose, but Escape closes them.
- **The tab order follows the visual order** (2.4.3). No positive `tabindex`; `tabindex="0"` only on what does not receive focus natively and needs it (a scrolling code block, a wide table).
- **What appears on hover also appears on focus.** Hidden row actions (menu bar, lists) are always in the tab order and show when focused.
- **Skip to content** (2.4.1): `app-shell` has a hidden link that appears on focus and leads to `<main>`.
- **App shortcuts** always with a modifier (⌘). There are no single-key shortcuts (2.1.4).

Keys expected in each pattern:

| Pattern | Keys |
|---|---|
| Button, link | Tab to reach it; Return (and Space on the button) to activate. |
| Switch, checkbox | Space changes the value. |
| Option group | Tab enters and leaves the group; the arrows change the option. |
| Tabs | Only the active one is in the tab order; ← and → change tabs; Home and End go to the ends. |
| Modal and side panel | Escape closes (except `variant="cover"`); Tab cycles only through the modal. |
| Tooltip | Appears on focus; Escape hides it without moving the focus. |
| Menu bar panel | ↑ and ↓ move the highlight; Home and End; Return activates; → enters the row's actions and ← goes back. |

## Focus

- **Always visible** (2.4.7): 2 px ring in `focus` with a 2 px offset, with `focus-visible`. Meets 3:1 on every surface ([foundations](foundations.md#checked-contrast)). Never removed without putting another in its place.
- **Never obscured** (2.4.11): the sticky header of a view reserves its height with `scroll-padding-top`, so the focused control does not end up under it when tabbing. The [toast](../glossary.md#toast) region leaves the footer of modals and panels free, where their actions go.
- **Where the focus goes:**

| When… | The focus goes to… |
|---|---|
| A modal or side panel opens | Its first control, or the title if it has no controls. In `confirm-modal`, to “Cancel”. |
| A modal closes | What opened it. If it no longer exists (the [project](../glossary.md#proyecto) was removed), to the view's `h1`. |
| A form is submitted with errors | The first invalid field. |
| The view changes without reloading | The `h1` of the new view, and the window title changes. |
| An item is removed from a list | The next item; if it was the last, the previous one; if the list ends up empty, the main action of the empty state. |
| A refresh arrives ([polling](../glossary.md#sondeo-periodico) or *push*) | It does not move. The refresh does not change the scroll position either. |

A Livewire refresh must not recreate the element that has the focus: every repeated element carries a stable `wire:key`.

## Names, roles and structure

- **Everything clickable has an accessible name** (4.1.2). An icon-only button carries `aria-label` and a tooltip with the same text, with verb and object: “Stop shop”, not “Stop” or «Detener».
- **The [visible name](../glossary.md#nombre-visible) is inside the accessible name** (2.5.3): if the button says “Copy”, its name starts with “Copy” (“Copy .env”), so voice control works by saying what is on screen.
- **Regions:** `<nav>` (sidebar, with a name), `<main>` and, inside it, `<header>` with the `page-header`. A single `h1` per view; levels are not skipped (1.3.1, 2.4.6).
- **Window title** (2.4.2): “<view> · Dockyard”; in the detail, the project's name: “shop · Dockyard”.
- **Language** (3.1.1 and 3.1.2): `<html lang>` is the interface language (`es` or `en`). Logs and the output of [operations](../glossary.md#operacion) are in English: their block carries `lang="en"` so the reader does not pronounce them as Spanish. The same goes for a loose text in the other language, such as “English” in the language selector (`radio` with `lang`).
- **Relationships in the markup, not only on screen** (1.3.1): labels with `for`, descriptions and errors with `aria-describedby`, data lists with `<dl>`, tables with `<th scope>` and `<caption>`.
- **Images:** a project's [thumbnail](../glossary.md#miniatura) carries `alt` (“Screenshot of shop”), except in the project list: there it repeats the name's link, so its link is kept out of the tab order and away from readers (`tabindex="-1"`, `aria-hidden`) and the image carries `alt=""`; decorative icons, `aria-hidden`; the logo next to the name “Dockyard”, `alt=""`.

## Color and contrast

- **Text, 4.5:1; marks and control borders, 3:1** (1.4.3 and 1.4.11), in light and in dark. The [token](../glossary.md#token-de-diseno) pairs are checked in [foundations](foundations.md#checked-contrast) and a test (`tests/Unit/DesignTokensTest.php`) checks them again on every token change.
- **A new text and background pair is added to that table before it is used.** If it is not in the table, it is not used.
- **No translucent text.** Lowering the text's opacity changes its contrast without the test seeing it. That is why, in a highlighted row of the menu bar panel, the secondary text is full `on-accent`: at 80 % it came to 4:1. `opacity-disabled` and `faint` are only for what is disabled and decorative, which WCAG does not measure.
- **Color never goes alone** (1.4.1):

| Where | What goes with the color |
|---|---|
| Status of a project, [add-on](../glossary.md#complemento) or container | The word from the [status map](foundations.md#status-map). If it does not fit (collapsed sidebar), accessible name and tooltip. |
| Success and error | A distinct icon (`check-circle`, `x-circle`) besides the word. |
| Field with an error | Icon and message under the field. |
| Link inside a text | Underline. |
| Tab with a warning or an operation in progress | Hidden text (“, operation in progress”). |
| Chosen option in a group | The fill or the border width changes, not only the hue. |

- **Brand colors:** monograms follow the rule in [foundations](foundations.md#brand-colors-monograms) (white or `ink`, darkening the background if needed) and always carry the framework's name.

## Size, text and zoom

- **Targets of at least 24×24 px** (2.5.8). That is why the `xs` button is 24 px, and so are the rows and actions of the menu bar panel (`menu-row`). A 16 px checkbox complies because its label activates it too.
- **Zoom up to 200 %** (1.4.4) with ⌘+ and ⌘−. With the minimum window (960×640) at 200 %, the view measures 480×320 CSS px, so everything is designed to keep working down to 480 px wide: the sidebar hides below `lg`, data lists stack the key above the value and tables scroll horizontally inside their card.
- **Text spacing** (1.4.12): no fixed height cuts the text if the line height goes up to 1.5. Fixed heights (controls, menu rows) leave room for one line at that line height.
- **Content on hover or focus** (1.4.13): the tooltip closes with Escape, the pointer can move over it without it disappearing, and it does not go away by itself.

## Motion and time

- **“Reduce motion” is always respected:** with `prefers-reduced-motion: reduce`, transitions drop to 0 ms except opacity fades, and the pulse and the ripple stop ([foundations](foundations.md#motion)).
- **Nothing decorative moves for more than 5 s** (2.2.2). The ripple of the router dot is emitted three times on activation and stops.
- **Progress indicators:** the pulse of the `busy` dot and the `loading` icon last as long as the operation. They are considered essential, because they are the signal that work is in progress, and they always go with the operation's text (“Starting…”), which says the same without motion.
- **Nothing flashes** more than three times per second (2.3.1).
- **No time limits for the user** (2.2.1). Success toasts go away after 5 s, but their timer pauses with the pointer or the focus on them, and what they say can also be seen in the view (the status, the Activity tab). Error toasts stay until closed.

## Forms

- A visible label on every control (3.3.2); the placeholder never replaces it.
- Errors are identified with text, next to the field (3.3.1), and say how to fix them (3.3.3). Wording in [content.md](content.md#errors).
- Actions that cannot be undone ask for confirmation ([patterns](patterns.md#confirming-destructive-actions)).
- The same data is not asked for twice in the same process (3.3.7): adding a project proposes what was detected and the assistant remembers what was already answered.
- Dockyard does not ask for passwords in its interface (3.3.8). When administrator permissions are needed, the system dialog asks for them.

## Status messages

- **Announced** (4.1.3): the result of what the user launched from that window (toast), an error that appears in response to something (`callout` with `live`) and “Copied”.
- **Not announced:** what changes by itself (polling, *push* from another process, the CLI). The reader finds it on arrival, but it does not interrupt.
- Live regions exist from page load; if they were created when the message is shown, the reader would not announce it.
- `danger` uses `assertive` only if it blocks what the user was trying to do; everything else, `polite`.

## Pointer

- Nothing requires dragging (2.5.7) or multi-finger gestures (2.5.1). Moving the window is up to the system.
- Actions run on release, not on press (2.5.2): met by using `<button>` and `click`.

## Menu bar panel

It is a menu, not a page, and it is used with the keyboard like a macOS menu:

- `role="menu"` with one `menuitem` per row. When it opens, the highlight goes to the first row.
- The row's actions (start or stop, open the console) are always in the accessibility tree, with a name (“Stop shop”), even though they only show when the row is highlighted.
- The status dot carries hidden text with the status; an operation in progress is read in the row (“shop, Starting…”).
- The panel's window is a document even though its content is a menu: it carries `<main>` and a hidden `h1`, “Dockyard”.
- Escape closes the panel (to be verified, see [below](#points-to-verify)).

## Router error pages

Caddy serves them when a project is off or the domain is not registered. Since they do not use the app:

- They copy the token values (already checked) and follow `prefers-color-scheme`.
- `<html lang>` in the chosen language, a `<title>` that states the error, an `h1` and the text of what to do.
- No animations.

## How it is tested

Automated tests find part of the failures. The rest shows up when using the app with the keyboard and with a screen reader, so the manual review is mandatory.

| What | How | When |
|---|---|---|
| Token contrast | `DesignTokensTest` compares each documented pair in light and in dark. | On every change to `tokens.css` (already exists). |
| Markup of each component | Render test: roles, `aria-*`, label association, names and variants. | With each component. |
| Component [gallery](../glossary.md#galeria) | `tests/Browser/Gallery/AccessibilityTest.php` and `OverlaysAccessibilityTest.php`: [Pest](../glossary.md#pest) browser tests over the gallery (`/gallery`, only locally and in tests) with every component and state, in light and in dark (`inDarkMode()`), also with a modal, a side panel and notices open, with `assertNoAccessibilityIssues(2)`: they fail on issues of moderate level or higher. | When a component changes. |
| Real screens | `tests/Browser/Pages/`: the same test over the five screens, with projects and add-ons in different statuses (Projects, also with the add panel open; the detail in each tab; Add-ons, also with its panel in each section; Settings, and the menu bar), in light and in dark. Also the first steps of the assistant, and that the focus goes to the `h1` when the view changes. | When a screen changes. |
| Keyboard | Browser tests that walk with keys (`keys()`) through the patterns with their own logic: modal (focus on open, Escape, focus return), tabs, option group and menu bar panel. They are in `tests/Browser/Gallery/KeyboardTest.php`. | When one of those patterns changes. |
| Manual review | The list below. | Every change that touches the interface, before the commit. |

`assertNoAccessibilityIssues()` comes from Pest's browser plugin, which uses [Playwright](../glossary.md#playwright).

### Manual review

1. **Keyboard only:** walk through the view with Tab and Shift+Tab. You can always see where the focus is, the order makes sense and everything can be done.
2. **VoiceOver** (⌘F5 on macOS): walk with VO+→ and open the rotor (VO+U). Each control says what it is and what it does, the headings reflect the structure and statuses are read with their word.
3. **Zoom to 200 %** with the window at its minimum: nothing is cut off or overlaps.
4. **Light and dark.**
5. **Reduce motion** (System Settings → Accessibility → Display): nothing moves except the fades.
6. **Texts:** every icon button has a name and a tooltip, and no status depends on color alone.

## Exceptions

There are none today. If a case cannot meet a criterion, it is noted here with the criterion, where, why and how it will be resolved, and the owner approves it.

Resolved when these rules were defined (2026-12-04): in the menu bar panel, the secondary text of a highlighted row (4:1 → full `on-accent`, 5.32:1) and the size of the rows and their actions (22 and 20 px → 24 px, criterion 2.5.8); and the router ripple, which repeated endlessly (criterion 2.2.2).

## Points to verify

Checked in the real app:

- That the [NativePHP](../glossary.md#nativephp) app menu brings zoom (⌘+, ⌘−, ⌘0). If not, it is added.
- That the menu bar panel receives focus when it opens and that the page can close it with Escape.
- That VoiceOver reads `role="menu"` correctly inside the panel, which is a web window without a title bar.
