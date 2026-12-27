# Foundations

The base values of Dockyard's [Design System](../glossary.md#design-system): color, typography, spacing, sizes, radii, shadows, motion and layers. The source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd)); this document mirrors it [token](../glossary.md#token-de-diseno) by token. A change starts there and is copied here and into `resources/css/tokens.css` in the same commit.

Views use **only** these tokens, through the Tailwind utilities they generate (the “In Tailwind” column). No raw palette colors (`zinc-500`) and no arbitrary values (`p-[13px]`).

## Principles

1. **Native first.** System font, desktop density, system title bar and the system appearance.
2. **Status is understood at a glance and never by color alone.** Every status carries a word; its marks have their own shape or text.
3. **Calm.** Cool neutrals and a single blue accent, reserved for the main action and for status.
4. **Accessible by default.** AA contrast in both themes, keyboard, visible focus and respect for “Reduce motion”.
5. **Roles, not colors.** Semantic tokens in views, never the palette.

## How they are named in Tailwind

`resources/css/tokens.css` declares each token in the Tailwind v4 namespace it belongs to, inside `@theme`. The dark theme overrides the colors and shadows under the `.dark` class.

| Family | Variable | Utilities |
|---|---|---|
| Color | `--color-<name>` | `bg-canvas`, `text-muted`, `border-subtle`, `ring-focus`, `fill-success`… |
| Text style | `--text-<name>` with `--line-height`, `--font-weight` and `--letter-spacing` | `text-body`, `text-caption` |
| Font family | `--font-sans`, `--font-mono` | `font-sans`, `font-mono` |
| Spacing | `--spacing: 4px` (the base) | `p-4`, `gap-2`, `mt-0.5`: step N measures N × 4 px |
| Size | `--spacing-<name>` | `h-control-md`, `size-icon-sm`, `w-menu-width` |
| Aspect ratio | `--aspect-<name>` | `aspect-thumbnail` |
| Radius | `--radius-<name>` | `rounded-lg`, `rounded-menu` |
| Shadow | `--shadow-<name>` | `shadow-xs` |
| Easing | `--ease-<name>` | `ease-standard` |
| Duration, layer and opacity | variables without a Tailwind namespace | `duration-(--duration-fast)`, `z-(--z-popover)`, `opacity-(--opacity-disabled)` |

A token has the same name in the Design System artifact, in this document and in `tokens.css`, except for the Tailwind family prefix.

## Color

Two themes: **light** and **dark**. The app follows the system appearance and can be pinned from Settings.


### Surfaces

| Token | Light | Dark | Use |
|---|---|---|---|
| `canvas` | `oklch(0.985 0 0)` | `oklch(0.21 0.006 285.885)` | Background of the main window and of the sidebar. Carries `ink` and `muted` text. |
| `surface` | `#ffffff` | `oklch(0.245 0.006 286)` | Cards, tables and panels on `canvas`. Carries `ink` and `muted` text. |
| `surface-raised` | `#ffffff` | `oklch(0.274 0.006 286.033)` | What floats: modals, side panels, menus, [toasts](../glossary.md#toast) and tooltips. In dark it is lighter than `surface` so the elevation shows without a shadow. |
| `surface-sunken` | `oklch(0.967 0.001 286.375)` | `oklch(0.185 0.005 286)` | Wells: code blocks, logs, read-only fields and the empty area of a [thumbnail](../glossary.md#miniatura). |
| `hover` | `oklch(0.94 0.004 286.32)` | `oklch(0.3 0.007 286)` | Background of a row, a navigation item or a ghost button under the pointer. It does not mark selection: that is `accent-soft`. |
| `backdrop` | `rgb(0 0 0 / 0.4)` | `rgb(0 0 0 / 0.6)` | Dimmed background behind a modal and behind the sidebar when it opens over the content. Never carries text. |

### Borders

| Token | Light | Dark | Use |
|---|---|---|---|
| `subtle` | `oklch(0.92 0.004 286.32)` | `oklch(0.32 0.008 286)` | Default border (`border-subtle`): cards, separators, table dividers and sticky headers. Decorative: needs no contrast. |
| `strong` | `oklch(0.65 0.015 286)` | `oklch(0.58 0.015 286)` | Border of the controls identified by their border (fields, checkboxes, switch off). 3:1 on `canvas`, `surface` and `surface-raised` in both themes. |

### Text

| Token | Light | Dark | Use |
|---|---|---|---|
| `ink` | `oklch(0.21 0.006 285.885)` | `oklch(0.967 0.001 286.375)` | Main text and headings, on any surface. |
| `muted` | `oklch(0.52 0.016 285.938)` | `oklch(0.705 0.015 286.067)` | Secondary text: descriptions, metadata, placeholders and table headers. 4.5:1 on every surface and on `hover`. |
| `faint` | `oklch(0.705 0.015 286.067)` | `oklch(0.552 0.016 285.938)` | Disabled text and decorative icons only. Does not reach 4.5:1: never for information. |

### Accent and focus

| Token | Light | Dark | Use |
|---|---|---|---|
| `accent` | `oklch(0.54 0.21 265)` | `oklch(0.54 0.21 265)` | Dockyard blue (oklch, hue 265). Fill of the main action, the current navigation item, switches on and active tabs. Carries `on-accent` text. |
| `accent-hover` | `oklch(0.47 0.2 265)` | `oklch(0.47 0.2 265)` | `accent` under the pointer or when pressed. Carries `on-accent` text. |
| `accent-ink` | `oklch(0.54 0.21 265)` | `oklch(0.72 0.14 265)` | The accent as text or icon: links, current navigation item, text on `accent-soft`. |
| `accent-soft` | `oklch(0.97 0.02 265)` | `oklch(0.3 0.08 265)` | Accent-tinted background: selected item, badge of an [operation](../glossary.md#operacion) in progress. Carries `accent-ink` text. |
| `on-accent` | `#ffffff` | `#ffffff` | Text and icons on `accent` and `accent-hover`. |
| `focus` | `oklch(0.54 0.21 265)` | `oklch(0.72 0.14 265)` | Keyboard focus ring: 2 px solid with a 2 px offset. 3:1 on every surface. |

### Statuses

| Token | Light | Dark | Use |
|---|---|---|---|
| `neutral` | `oklch(0.6 0.016 286)` | `oklch(0.58 0.015 286)` | Mark of the stopped or unknown status (dot, icon). Always with its text next to it. |
| `busy` | `{accent}` | `{accent-ink}` | Mark of the in-progress status (pulsing dot). It is the accent: “in progress” no longer uses a blue of its own. |
| `success` | `oklch(0.627 0.194 149.214)` | `oklch(0.723 0.219 149.579)` | Mark of running or correct (dot, check icon). Always with text or a shape of its own: it cannot be told apart from `danger` by color alone. |
| `success-ink` | `oklch(0.51 0.15 150.069)` | `oklch(0.792 0.209 151.711)` | Success text on `surface`, `surface-raised` and `success-soft`; strings and finished steps in code blocks. |
| `success-soft` | `oklch(0.982 0.018 155.826)` | `oklch(0.28 0.05 150)` | Background of success badges and notices. Carries `success-ink` text. |
| `warning` | `oklch(0.666 0.179 58.318)` | `oklch(0.769 0.188 70.08)` | Mark of partial, warning or pending (dot, triangle icon). |
| `warning-ink` | `oklch(0.555 0.163 48.998)` | `oklch(0.828 0.189 84.429)` | Warning text on `surface`, `surface-raised` and `warning-soft`. |
| `warning-soft` | `oklch(0.987 0.022 95.277)` | `oklch(0.29 0.05 70)` | Background of warning badges and notices. Carries `warning-ink` text. |
| `danger` | `oklch(0.577 0.245 27.325)` | `oklch(0.577 0.245 27.325)` | Error mark and fill of the destructive action. Carries `on-danger` text. |
| `danger-hover` | `oklch(0.505 0.213 27.518)` | `oklch(0.505 0.213 27.518)` | `danger` under the pointer or when pressed. Carries `on-danger` text. |
| `danger-ink` | `oklch(0.505 0.213 27.518)` | `oklch(0.704 0.191 22.216)` | Error text and text of the unfilled destructive action, on `surface`, `surface-raised` and `danger-soft`. |
| `danger-soft` | `oklch(0.971 0.013 17.38)` | `oklch(0.29 0.06 25)` | Background of error notices and of the hover of a ghost destructive action. Carries `danger-ink` text. |
| `on-danger` | `#ffffff` | `#ffffff` | Text and icons on `danger` and `danger-hover`. |
| `info` | `oklch(0.588 0.158 241.966)` | `oklch(0.685 0.169 237.323)` | Informational mark (information icon). |
| `info-ink` | `oklch(0.5 0.134 242.749)` | `oklch(0.746 0.16 232.661)` | Informational text on `surface`, `surface-raised` and `info-soft`. |
| `info-soft` | `oklch(0.977 0.013 236.62)` | `oklch(0.29 0.05 240)` | Background of informational notices. Carries `info-ink` text. |

### Checked contrast

Every text pair meets 4.5:1 and every control border, focus ring or status mark meets 3:1 ([WCAG](../glossary.md#wcag) 2.2 AA), in both themes. `busy` is an alias: `accent` in light and `accent-ink` in dark.

| Foreground | Background | Minimum | Light | Dark |
|---|---|---|---|---|
| `ink` | `canvas` | 4.5:1 | 16.98 | 16.11 |
| `ink` | `surface` | 4.5:1 | 17.73 | 14.76 |
| `ink` | `surface-raised` | 4.5:1 | 17.73 | 13.53 |
| `ink` | `surface-sunken` | 4.5:1 | 16.11 | 16.94 |
| `ink` | `hover` | 4.5:1 | 14.86 | 12.41 |
| `muted` | `canvas` | 4.5:1 | 5.29 | 6.74 |
| `muted` | `surface` | 4.5:1 | 5.53 | 6.18 |
| `muted` | `surface-raised` | 4.5:1 | 5.53 | 5.66 |
| `muted` | `surface-sunken` | 4.5:1 | 5.02 | 7.09 |
| `muted` | `hover` | 4.5:1 | 4.63 | 5.19 |
| `accent-ink` | `canvas` | 4.5:1 | 5.09 | 7.05 |
| `accent-ink` | `surface` | 4.5:1 | 5.32 | 6.46 |
| `accent-ink` | `surface-raised` | 4.5:1 | 5.32 | 5.92 |
| `accent-ink` | `accent-soft` | 4.5:1 | 4.86 | 5.48 |
| `on-accent` | `accent` | 4.5:1 | 5.32 | 5.32 |
| `on-accent` | `accent-hover` | 4.5:1 | 7.20 | 7.20 |
| `on-danger` | `danger` | 4.5:1 | 4.76 | 4.76 |
| `on-danger` | `danger-hover` | 4.5:1 | 6.42 | 6.42 |
| `success-ink` | `surface` | 4.5:1 | 5.32 | 9.15 |
| `success-ink` | `surface-raised` | 4.5:1 | 5.32 | 8.39 |
| `success-ink` | `surface-sunken` | 4.5:1 | 4.83 | 10.50 |
| `success-ink` | `success-soft` | 4.5:1 | 5.08 | 8.07 |
| `warning-ink` | `surface` | 4.5:1 | 5.05 | 9.46 |
| `warning-ink` | `surface-raised` | 4.5:1 | 5.05 | 8.67 |
| `warning-ink` | `warning-soft` | 4.5:1 | 4.87 | 8.29 |
| `danger-ink` | `surface` | 4.5:1 | 6.42 | 5.62 |
| `danger-ink` | `surface-raised` | 4.5:1 | 6.42 | 5.15 |
| `danger-ink` | `danger-soft` | 4.5:1 | 5.88 | 5.00 |
| `info-ink` | `surface` | 4.5:1 | 5.85 | 7.44 |
| `info-ink` | `surface-raised` | 4.5:1 | 5.85 | 6.82 |
| `info-ink` | `info-soft` | 4.5:1 | 5.49 | 6.43 |
| `strong` | `canvas` | 3:1 | 3.11 | 4.13 |
| `strong` | `surface` | 3:1 | 3.24 | 3.78 |
| `strong` | `surface-raised` | 3:1 | 3.24 | 3.47 |
| `focus` | `canvas` | 3:1 | 5.09 | 7.05 |
| `focus` | `surface` | 3:1 | 5.32 | 6.46 |
| `focus` | `surface-raised` | 3:1 | 5.32 | 5.92 |
| `focus` | `surface-sunken` | 3:1 | 4.83 | 7.42 |
| `accent` | `canvas` | 3:1 | 5.09 | 3.33 |
| `accent` | `surface` | 3:1 | 5.32 | 3.05 |
| `neutral` | `canvas` | 3:1 | 3.79 | 4.13 |
| `neutral` | `surface` | 3:1 | 3.96 | 3.78 |
| `neutral` | `surface-raised` | 3:1 | 3.96 | 3.47 |
| `success` | `canvas` | 3:1 | 3.08 | 7.98 |
| `success` | `surface` | 3:1 | 3.22 | 7.31 |
| `success` | `surface-raised` | 3:1 | 3.22 | 6.70 |
| `warning` | `canvas` | 3:1 | 3.06 | 8.26 |
| `warning` | `surface` | 3:1 | 3.19 | 7.57 |
| `warning` | `surface-raised` | 3:1 | 3.19 | 6.94 |
| `danger` | `canvas` | 3:1 | 4.56 | 3.72 |
| `danger` | `surface` | 3:1 | 4.76 | 3.41 |
| `danger` | `surface-raised` | 3:1 | 4.76 | 3.13 |
| `info` | `canvas` | 3:1 | 3.85 | 6.53 |
| `info` | `surface` | 3:1 | 4.02 | 5.99 |
| `info` | `surface-raised` | 3:1 | 4.02 | 5.49 |

`faint` does not appear: it is only for what is disabled and decorative, which WCAG does not require.

### Hover on each surface

`hover` is painted on `canvas` (sidebar), `surface` and `surface-raised` (rows, ghost and secondary buttons, catalog cards) and `surface-sunken` (the unselected option of a segmented control). For the pointer to show, `hover` must contrast at least 1.08:1 with each of them. It is not a WCAG requirement: it is this Design System's minimum.

| Hover | On | Minimum | Light | Dark |
|---|---|---|---|---|
| `hover` | `canvas` | 1.08:1 | 1.14 | 1.30 |
| `hover` | `surface` | 1.08:1 | 1.19 | 1.19 |
| `hover` | `surface-raised` | 1.08:1 | 1.19 | 1.09 |
| `hover` | `surface-sunken` | 1.08:1 | 1.08 | 1.37 |

### Status map

A single map for badges, dots and icons: no other place decides which color a status carries.

| Status | Word | Mark | Badge |
|---|---|---|---|
| Running | “Running” | `success` | `success-soft` + `success-ink` |
| Partial | “Partially running” | `warning` | `warning-soft` + `warning-ink` |
| Operation in progress | operation label + “…” | `busy`, pulsing | `accent-soft` + `accent-ink` |
| Error | “Failed”, “Not responding” | `danger` | `danger-soft` + `danger-ink` |
| Stopped | “Stopped” | `neutral` | `surface-sunken` + `muted` |
| Docker unavailable | “Docker unavailable” | `neutral` | `surface-sunken` + `muted` |

An operation in progress takes priority over the status. A project with services the user stopped by hand stays “Running”, and a `muted` note next to the status says how many: “1 stopped by you”. A container that fails and that Docker starts again over and over leaves its project or add-on “Partially running”, and the same note says it: “1 keeps restarting” on a project, “Keeps restarting” on an add-on, which has only one. With both, that one goes first: “1 keeps restarting · 1 stopped by you”. Success and error are told apart by their word and their icon (`check-circle` versus `x-circle`), not by hue.

### Brand colors (monograms)

The framework and [add-on](../glossary.md#complemento) colors (`ProjectDetector`, `AddonType`) are not tokens: they belong to each brand and are not changed. The monogram uses them like this:

- Flat color, without the current gradient.
- White text if it reaches 4.5:1.
- If it does not and the color is light (oklch lightness of 0.65 or more), the light theme's `ink` text. This happens today with one color, JavaScript `#d4b106`.
- Otherwise, the background is darkened in oklch, with the same hue, just enough for white to reach it. This happens today with 4 colors: PHP `#777bb4`, Laravel `#ff2d20` → `#ec0501`, [Vite](../glossary.md#vite) `#646cff` and MariaDB `#c0765a`.
- The framework's name always goes with the monogram or in its accessible name.

### Code blocks

Code blocks and logs use `surface-sunken` with a `subtle` border, and follow the appearance: the highlighting ([Phiki](../glossary.md#phiki), local and with no external services, and `LogHighlighter` for logs) paints with tokens, without colors of its own.

| What | Token |
|---|---|
| Text | `ink` |
| Strings, `.env` values | `success-ink` |
| YAML keys, Caddyfile directives, commands | `accent-ink` |
| Numbers, booleans, `null`, shell options | `warning-ink` |
| Variables, YAML anchors | `info-ink` |
| Comments, punctuation, line numbers | `muted` |
| Logs: error, warning, info | `danger-ink`, `warning-ink`, `accent-ink`, in bold |
| Logs: finished step (“Started”), stopped, container, time | `success-ink` in bold, `warning-ink`, `info-ink`, `muted` |

## Typography

No fonts are loaded: the system font is used.

| Family | Stack |
|---|---|
| `sans` | `-apple-system, BlinkMacSystemFont, "SF Pro Text", ui-sans-serif, system-ui, sans-serif` |
| `mono` | `ui-monospace, "SF Mono", SFMono-Regular, Menlo, monospace` |

| Style | Family | Size / line height | Weight | Use |
|---|---|---|---|---|
| `display` | `sans` | 24px / 32px | 600, letter spacing -0.01em | Page title (h1), one per view. |
| `title` | `sans` | 16px / 24px | 600 | Title of a card, a modal and a side panel. |
| `heading` | `sans` | 14px / 20px | 500 | Row title, field label, table header. |
| `body` | `sans` | 14px / 20px | 400 | Default text of the main window. |
| `small` | `sans` | 13px / 18px | 400 | Descriptions under a title and the whole menu bar panel (compact density). |
| `caption` | `sans` | 12px / 16px | 400 | Metadata, badges, field hints and table footers. |
| `micro` | `sans` | 11px / 14px | 600 | Monogram initials, uppercase labels of code blocks and section titles of the menu bar panel. Never for sentences. |
| `code` | `mono` | 12px / 20px | 400 | Code blocks and logs. |
| `code-inline` | `mono` | 13px / 20px | 400 | Paths, ports, [slugs](../glossary.md#slug) and commands inside a sentence or a table. |

Changing figures (ports, counters, times) use `tabular-nums`.

## Spacing

4 px scale. Views use only these steps; in Tailwind, step `space-N` is the utility with N (`p-4`, `gap-1.5`).

| Token | Value | Use |
|---|---|---|
| `space-0.5` | 2px | Minimum gap between a title and its description. |
| `space-1` | 4px | Between an icon and its text in compact controls; gap between menu rows. |
| `space-1.5` | 6px | Gap between a status dot and its text. |
| `space-2` | 8px | Between controls in a group; padding of the menu bar. |
| `space-2.5` | 10px | Horizontal padding of menu rows. |
| `space-3` | 12px | Between the contents of a row; between check rows. |
| `space-4` | 16px | Padding of code blocks and notices; between the fields of a form. |
| `space-5` | 20px | Padding of compact cards. |
| `space-6` | 24px | Padding of cards and modals; between cards. |
| `space-8` | 32px | Padding of the main view on wide screens; between sections; takes the floating button of the closed sidebar to the window's edge. |
| `space-10` | 40px | No fixed use. |
| `space-12` | 48px | Spacing of empty states. |
| `space-20` | 80px | Room at the bottom of the assistant, above its fixed action bar. |

### Densities

| Density | Where | How |
|---|---|---|
| Normal | Main window | `control-md` controls in forms and `control-sm` in card and row actions; cards with `space-6` padding and `space-6` between them. |
| Compact | Only the menu bar panel | `menu-row` rows with `small` text, `space-2.5` padding, `radius-menu` radius, and `accent` highlight with `on-accent` text, like a macOS menu. |

## Sizes

| Token | Value | Use |
|---|---|---|
| `control-xs` | 24px | Height of xs buttons (copy in a code block). |
| `control-sm` | 32px | Height of sm buttons and fields: card and row actions. |
| `control-md` | 40px | Height of default buttons and fields: forms and main action. |
| `icon-micro` | 16px | Icons inside buttons, rows and badges. |
| `icon-sm` | 20px | Icons of check rows and notices. |
| `icon-md` | 24px | Standalone icons and those of empty states. |
| `dot-sm` | 6px | Status dot inside a badge. |
| `dot-md` | 8px | Status dot in lists and tables. |
| `dot-lg` | 10px | Status dot of the [router](../glossary.md#router) in the sidebar. |
| `monogram-sm` | 28px | Add-on monogram in compact lists. |
| `monogram-md` | 36px | Monogram in lists and in the add preview. |
| `monogram-lg` | 48px | Monogram in the detail header. |
| `menu-row` | 24px | Height of a row of the menu bar panel. It is the WCAG 2.2 minimum for a target. |
| `menu-width` | 300px | Width of the menu bar panel; its height follows the content between 120 and 640 px. |
| `panel-sm` | 448px | Width of confirmation modals from md. |
| `panel-md` | 576px | Width of side panels (adding a [project](../glossary.md#proyecto), add-on) from md. |
| `window-min-width` | 960px | Minimum width of the main window; opens at 1240 px. |
| `window-min-height` | 640px | Minimum height of the main window; opens at 800 px. |
| `sidebar-width` | 240px | Width of the expanded sidebar. |
| `sidebar-collapsed-width` | 56px | Width of the collapsed sidebar (icons only). |
| `content-max-width` | 1152px | Maximum width of a view's content, centered. |
| `tooltip-max-width` | 280px | Maximum width of a tooltip. |

`window-min-width` and `window-min-height` are applied by `MainWindow` ([NativePHP](../glossary.md#nativephp)), not by the CSS; they are here so you design at the minimum.

## Aspect ratios

| Token | Value | Use |
|---|---|---|
| `aspect-thumbnail` | 16 / 10 | Site thumbnails: the screenshot is 1280×800. |

## Radii

| Token | Value | Use |
|---|---|---|
| `radius-sm` | 4px | Action buttons inside a menu row; compact badges. |
| `radius-menu` | 5px | Highlighted rows of the menu bar panel, like a macOS menu. |
| `radius-md` | 6px | Small monogram; small controls (xs button). |
| `radius-lg` | 8px | Controls (buttons, fields), medium monogram, code blocks and thumbnails. |
| `radius-xl` | 12px | Cards, modals, side panels and large monogram. |
| `radius-full` | 9999px | Status dots, badges and switches. |

## Borders

Always 1 px: `subtle` to separate and `strong` for the controls recognized by their border. Focus is a 2 px ring in `focus` with a 2 px offset.

## Shadows

| Token | Light | Dark | Use |
|---|---|---|---|
| `shadow-xs` | `0 1px 2px 0 rgb(0 0 0 / 0.05)` | `0 1px 2px 0 rgb(0 0 0 / 0.3)` | Standalone cards, monograms and the sticky header once it lifts off. |
| `shadow-md` | `0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1)` | `0 4px 6px -1px rgb(0 0 0 / 0.4), 0 2px 4px -2px rgb(0 0 0 / 0.4)` | Dropdown menus, tooltips and toasts. |
| `shadow-lg` | `0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1)` | `0 10px 15px -3px rgb(0 0 0 / 0.5), 0 4px 6px -4px rgb(0 0 0 / 0.5)` | Modals and side panels. |

In dark, elevation shows mostly through the surface (`surface-raised` lighter than `surface`); the shadow goes along with it.

## Motion

| Token | Value | Use |
|---|---|---|
| `duration-fast` | `120ms` | Hover, press and color changes. |
| `duration-base` | `200ms` | Opening and closing menus, tooltips and toasts. |
| `duration-slow` | `300ms` | Modals and side panels. |
| `ease-standard` | `cubic-bezier(0.2, 0, 0, 1)` | Entrances and size changes. |
| `ease-exit` | `cubic-bezier(0.4, 0, 1, 1)` | Exits: what closes speeds up as it leaves. |

- Only two things animate on their own: the pulse of the `busy` dot while an operation is in progress, and the ripple of the router dot, which is emitted three times (1 s each) when the router becomes active and then stops. Nothing decorative moves for more than 5 s (WCAG 2.2.2).
- With `prefers-reduced-motion: reduce`, transitions drop to 0 ms except opacity fades, and the pulse and the ripple stop: the dot stays still.

## Layers

| Token | Value | Use |
|---|---|---|
| `z-sticky` | 10 | Sticky headers inside a panel. |
| `z-header` | 20 | Sticky header of the view. |
| `z-sidebar` | 30 | The sidebar and its floating button: above the view's sticky header and, below lg, opened over the content. |
| `z-popover` | 60 | Dropdown menus and tooltips, also inside a modal. |

## Opacity

| Token | Value | Use |
|---|---|---|
| `opacity-disabled` | 0.5 | Disabled controls. |

## Iconography

- Inline SVG Heroicons: `micro` (16 px, solid) in buttons, rows and badges; `mini` (20 px) and `outline` (24 px) standalone. The icon takes the color of the text it goes with.
- An icon on its own, without text, carries an accessible name and a tooltip.
- No emojis.

## Logo

A whale made of pieces in several blues, in 3D. The originals and the script that generates every icon are in [docs/diseno/logotipo/](../../diseno/logotipo/); also in the Design System artifact (`assets/Logos/`).

| Version | File | When |
|---|---|---|
| Whale | [logotipo/ballena.png](../../diseno/logotipo/ballena.png) | The original, on transparent: materials and the source of the others. |
| Whale and name | [logotipo/ballena-y-nombre.png](../../diseno/logotipo/ballena-y-nombre.png) | Materials with a light background: the whale above “Dockyard”. |
| App icon | [public/icon.png](../../../public/icon.png) and `icon.icns` | Dock, Finder and the DMG. The whale on an off-white macOS rounded square (`#f4f5f8`, with a soft gradient), on Apple's grid: 824 px of 1024. |
| Small whale | [resources/images/logo-small.png](../../../resources/images/logo-small.png) | Next to the name in the sidebar, 28 px wide, also when collapsed. |
| Favicon | [public/favicon.ico](../../../public/favicon.ico) | Browser tabs, from 16 to 256 px. |
| Silhouette | [resources/images/menuBarIconTemplate.png](../../../resources/images/menuBarIconTemplate.png) and `@2x` | macOS menu bar (*template* image): the whale in black with the eye cut out, 26 × 18 pt. |

- The whale is not recolored, rotated or cropped, and no shadows of its own are added to it. Its colors are fixed and look the same on light and dark `canvas`. Only the silhouette takes the color macOS gives it.
- Outside the app icon, the whale goes alone, without a square.
- Next to the name: the whale on the left and “Dockyard” in `heading`, separated by `space-1`. In the sidebar, the whale is centered over the navigation icons and the name starts where their text does.
- To change an icon, change the original and run the script again: `swift docs/diseno/logotipo/iconos.swift docs/diseno/logotipo/ballena.png <folder>`; the `icon.icns` comes out of its `icon.iconset` with `iconutil -c icns`.
