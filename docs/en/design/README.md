# Dockyard's Design System

[Español](../../diseno/README.md)

The [Design System](../glossary.md#design-system) sets how Dockyard's interface looks and behaves. Its source of truth is the **Dockyard** Design System artifact in Claude ([link](https://claude.ai/artifact/54BEiHqFGtXZ4jg9DV6Ksd), private to the owner until they share it); the repo mirrors it in two places:

- the Tailwind [design tokens](../glossary.md#token-de-diseno) in `resources/css/tokens.css`, which the code uses;
- this folder, `docs/diseno/`, which a person reads.

Every new interface starts here. If a component or a pattern is missing, it is defined in the Design System first and built afterwards.

The interface is built with its own library of Blade components, `<dock:…>`, in `resources/views/dock`; [components.md](components.md) describes their actual API.

## How to use it

Before writing a view, look in this order:

1. **[patterns.md](patterns.md):** if what you are building already has a pattern (a form, a confirmation, an empty state, an [operation](../glossary.md#operacion) in progress), follow it.
2. **[components.md](components.md):** the pattern is built with `<dock:…>` components and their documented variants.
3. **[foundations.md](foundations.md):** to place the components, semantic tokens only (`bg-surface`, `text-muted`, `gap-2`).
4. **[content.md](content.md) and [accessibility.md](accessibility.md):** the texts and the requirements checked before the view is considered done.

Rules:

- Views use **semantic tokens only**: no raw palette colors (`zinc-500`) and no arbitrary values (`p-[13px]`).
- Views use **`<dock:…>` components only**. A component's `class` attribute is for placing it (margins, width, position), never for changing how it looks.
- If something does not fit what exists, **it is not solved in the view**: the change is proposed (below) and built afterwards.
- Accessibility is part of the component's specification, not a pass at the end.

An architecture test (`tests/Feature/ViewsTest.php`) checks the first two rules in every view, and another that they all compile.

## Propose a change

A new component, variant, pattern or token, or a change to an existing one, follows this flow:

```mermaid
flowchart TD
    A[Something is needed that the<br>Design System does not have] --> B{Does an existing variant<br>or pattern solve it?}
    B -- Yes --> C[Use what exists]
    B -- No --> D[Proposal: what is missing, where it is used,<br>why the current one does not work<br>and the specification]
    D --> E{Does it clash with a rule<br>of the Design System?}
    E -- Yes --> F[State what changes<br>and what it affects]
    E -- No --> G[The owner reviews it<br>and approves it]
    F --> G
    G --> H[One commit: docs/diseno<br>and tokens.css if a token changes]
    H --> I[The component is built<br>with its tests]
    I --> J[Claude Code applies the approved change<br>to the Design System artifact in Claude]
```

1. **Check what exists.** A new variant of a component is better than a new component, and a component that already exists is better than both.
2. **Write the proposal** in the same shape as the document it changes. A component carries purpose, variants, sizes, states, Blade API and accessibility, as in [components.md](components.md). A token carries its light and dark value, its use and, if it is a color, its contrast with the colors it is combined with. The texts follow [content.md](content.md).
3. **Check consistency.** If the proposal contradicts a rule in this folder, state what changes and what it affects before touching anything.
4. **Approve.** The owner reviews the proposal and approves it. Once approved, whoever works on the change (Claude Code) applies it to the Design System artifact in Claude, which is the source of truth, through the Claude artifacts connector and following the artifact's own `SKILL.md`: it writes only under `project/` and leaves `project/design-system.json` for last. The owner no longer carries changes by hand. The *pull request* that modifies `docs/diseno/` is not merged until the approved change is in the artifact.
5. **Mirror it in the repo in a single commit:** `docs/diseno/` and, if a token changes, `resources/css/tokens.css`. The tests in `tests/Unit/DesignTokensTest.php` fail if a token is in one place and not the other, or if a documented color pair does not reach its minimum contrast.
6. **Build.** The component is written in `resources/views/dock` with its tests, and its entry in [components.md](components.md) is applied, already approved, to its card in the Design System artifact, as in step 4.

Typos and clarifications that change no value or behavior are fixed directly in `docs/diseno/`.

In the Design System artifact in Claude, each component's `preview.html` runs on another origin and does not load uploaded images (`/_blob/…`), even though the assets tab shows them: an image in a preview always goes inline, as `data:` or SVG.

## Documents

| Document | Contents |
|---|---|
| `README.md` | This file: usage and change flow. |
| [foundations.md](foundations.md) | Principles, color, typography, spacing, sizes, radii, borders, shadows, motion, layers and iconography. |
| [components.md](components.md) | Component catalog with variants, states, Blade API and accessibility. |
| [patterns.md](patterns.md) | Main window, menu bar, navigation, forms, confirmations, empty, loading and error states, operations, notifications and tables. |
| [accessibility.md](accessibility.md) | [WCAG](../glossary.md#wcag) 2.2 AA target: keyboard, focus, names, contrast, zoom, motion, announcements, and how it is tested. |
| [content.md](content.md) | Voice, tone, capitalization, vocabulary, each type of message and texts per operating system, in Spanish and English. |
