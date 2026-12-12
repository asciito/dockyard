<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * Every action that is pressed: a native <button>, or an <a> with `href`.
 *
 * With `loading="auto"` (the default) the button shows the spinner while the
 * Livewire request it started is running: its own `wire:click`, or the
 * `wire:submit` of its form when it is a submit button. Livewire marks the
 * element that started a request with `data-loading`; the spinner follows
 * that marker, and resources/js/dock/button.js mirrors it into `aria-busy`.
 *
 * The button keeps its width while loading: the spinner takes the place of
 * the icon, or, without one, sits centred over the text, which turns
 * transparent but stays the button's accessible name.
 *
 * A square button shows its label in a tooltip: it is the only text the
 * button has, so sighted users need it as much as screen readers.
 */
class Button extends Component
{
    /**
     * Colours of each variant. Hover only applies while the button is enabled.
     */
    private const VARIANTS = [
        'primary' => 'bg-accent text-on-accent not-disabled:hover:bg-accent-hover',
        'secondary' => 'border border-subtle bg-surface text-ink shadow-xs not-disabled:hover:bg-hover',
        'ghost' => 'text-ink not-disabled:hover:bg-hover',
        'danger' => 'bg-danger text-on-danger not-disabled:hover:bg-danger-hover',
        'danger-ghost' => 'text-danger-ink not-disabled:hover:bg-danger-soft',
        'menu' => 'text-muted not-disabled:hover:bg-on-accent/20 group-hover/menu-row:text-on-accent group-focus-within/menu-row:text-on-accent',
    ];

    /**
     * Type, radius and spacing of each size; the height is the size's
     * (ControlSize).
     *
     * @var array<string, array{text: string, radius: string, padding: string, gap: string}>
     */
    private const SIZES = [
        'xs' => [
            'text' => 'text-caption',
            'radius' => 'rounded-md',
            'padding' => 'px-2',
            'gap' => 'gap-1',
        ],
        'sm' => [
            'text' => 'text-small font-medium',
            'radius' => 'rounded-lg',
            'padding' => 'px-3',
            'gap' => 'gap-1.5',
        ],
        'md' => [
            'text' => 'text-body font-medium',
            'radius' => 'rounded-lg',
            'padding' => 'px-4',
            'gap' => 'gap-2',
        ],
    ];

    /**
     * Classes of the icon (or, without one, the text) and the spinner for
     * each way of loading. The class strings are whole so that Tailwind
     * finds them in this file.
     *
     * @var array<string, array{icon: string, text: string, spinner: string}>
     */
    private const LOADING_CLASSES = [
        LoadingMode::Click->value => [
            'icon' => 'group-data-loading/button:hidden',
            'text' => 'group-data-loading/button:opacity-0',
            'spinner' => 'hidden group-data-loading/button:block',
        ],
        LoadingMode::Submit->value => [
            'icon' => 'in-data-loading:hidden',
            'text' => 'in-data-loading:opacity-0',
            'spinner' => 'hidden in-data-loading:block',
        ],
        LoadingMode::Always->value => [
            'icon' => 'hidden',
            'text' => 'opacity-0',
            'spinner' => '',
        ],
        LoadingMode::Never->value => [
            'icon' => '',
            'text' => '',
            'spinner' => 'hidden',
        ],
    ];

    public function __construct(
        public string $variant = 'secondary',
        public string $size = 'md',
        public ?string $icon = null,
        public ?string $iconTrailing = null,
        public bool $square = false,
        public ?string $label = null,
        public ?string $href = null,
        public string $type = 'button',
        public bool|string $loading = 'auto',
    ) {
        if (! array_key_exists($variant, self::VARIANTS)) {
            throw new InvalidArgumentException(
                "Unknown button variant [{$variant}]. Use primary, secondary, ghost, danger, danger-ghost or menu."
            );
        }

        if (! array_key_exists($size, self::SIZES)) {
            throw new InvalidArgumentException("Unknown button size [{$size}]. Use xs, sm or md.");
        }

        if (! in_array($type, ['button', 'submit'], true)) {
            throw new InvalidArgumentException("Unknown button type [{$type}]. Use button or submit.");
        }

        if ($square && $label === null) {
            throw new InvalidArgumentException('A square button needs a label: it is its only accessible name.');
        }

        if ($variant === 'menu' && ! $square) {
            throw new InvalidArgumentException('A menu button is a square icon button: add square, icon and label.');
        }

        // Menu buttons are the row actions of the menu bar panel: always 24 px.
        if ($variant === 'menu') {
            $this->size = 'xs';
        }
    }

    public function tag(): string
    {
        return $this->href === null ? 'button' : 'a';
    }

    /**
     * Attributes the component sets on the element. Those written in the view
     * win, so a view can still pass its own `wire:target`.
     *
     * @return array<string, string>
     */
    public function elementAttributes(): array
    {
        $attributes = [];

        if ($this->href === null) {
            $attributes['type'] = $this->type;
        } else {
            $attributes['href'] = $this->href;
        }

        if ($this->square) {
            $attributes['aria-label'] = $this->label;
        }

        // A row action of the menu bar panel is an item of its menu; the menu moves the focus.
        if ($this->variant === 'menu') {
            $attributes['role'] = 'menuitem';
            $attributes['tabindex'] = '-1';
        }

        $mode = $this->loadingMode();

        if ($mode === LoadingMode::Always) {
            $attributes['disabled'] = 'disabled';
            $attributes['aria-busy'] = 'true';
        }

        if ($mode === LoadingMode::Click) {
            $attributes['data-dock-loading'] = 'click';
            $attributes['wire:loading.attr'] = 'disabled';
            $attributes['wire:target'] = $this->clickAction();
        }

        if ($mode === LoadingMode::Submit) {
            // Livewire already disables the submit button of a wire:submit form.
            $attributes['data-dock-loading'] = 'submit';
        }

        return $attributes;
    }

    public function classes(): string
    {
        $size = self::SIZES[$this->size];

        $classes = [
            'inline-flex shrink-0 cursor-pointer items-center justify-center whitespace-nowrap',
            'transition-colors duration-(--duration-fast) motion-reduce:transition-none',
            $this->focusClasses(),
            // A loading button is disabled too, but its text says what is happening: it keeps full contrast.
            'disabled:cursor-default disabled:not-aria-busy:opacity-(--opacity-disabled)',
            self::VARIANTS[$this->variant],
            $size['text'],
            $size['gap'],
        ];

        $controlSize = ControlSize::from($this->size);

        if ($this->square) {
            $classes[] = $controlSize->squareClass();
        } else {
            $classes[] = $controlSize->heightClass();
            $classes[] = $size['padding'];
        }

        $classes[] = $this->variant === 'menu' ? 'rounded-sm' : $size['radius'];

        if ($this->loadingMode() === LoadingMode::Click) {
            $classes[] = 'group/button';
        }

        if ($this->centresSpinner()) {
            $classes[] = 'relative';
        }

        return implode(' ', $classes);
    }

    /**
     * The focus ring. A menu button sits on a row highlighted in the accent,
     * where the usual ring would not show.
     */
    public function focusClasses(): string
    {
        if ($this->variant === 'menu') {
            return 'focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-on-accent';
        }

        return 'focus-visible:focus-ring';
    }

    public function iconClasses(): string
    {
        return self::LOADING_CLASSES[$this->loadingMode()->value]['icon'];
    }

    public function textClasses(): string
    {
        return self::LOADING_CLASSES[$this->loadingMode()->value]['text'];
    }

    public function spinnerClasses(): string
    {
        $classes = self::LOADING_CLASSES[$this->loadingMode()->value]['spinner'];

        if ($this->centresSpinner()) {
            $classes .= ' absolute inset-0 m-auto';
        }

        return $classes;
    }

    /**
     * Without an icon to replace, the spinner sits centred over the text.
     */
    public function centresSpinner(): bool
    {
        return $this->icon === null && $this->hasSpinner();
    }

    /**
     * Whether the spinner is rendered at all: links and buttons that never
     * load do not carry it.
     */
    public function hasSpinner(): bool
    {
        return $this->loadingMode() !== LoadingMode::Never;
    }

    public function loadingMode(): LoadingMode
    {
        if ($this->href !== null) {
            return LoadingMode::Never;
        }

        if ($this->loading === true || $this->loading === 'true') {
            return LoadingMode::Always;
        }

        if ($this->loading === false || $this->loading === 'false') {
            return LoadingMode::Never;
        }

        if ($this->loading !== 'auto') {
            throw new InvalidArgumentException("Unknown button loading [{$this->loading}]. Use auto, true or false.");
        }

        if ($this->clickAction() !== null) {
            return LoadingMode::Click;
        }

        if ($this->type === 'submit') {
            return LoadingMode::Submit;
        }

        return LoadingMode::Never;
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <{{ $tag() }} {{ $attributes->merge($elementAttributes())->class($classes()) }}>
                @if ($hasSpinner())
                    <dock:icon name="loading" class="{{ $spinnerClasses() }}" />
                @endif
                @if ($icon !== null)
                    <dock:icon :name="$icon" class="{{ $iconClasses() }}" />
                @endif
                @if ($centresSpinner())
                    <span class="{{ $textClasses() }}">{{ $slot }}</span>
                @else
                    {{ $slot }}
                @endif
                @if ($iconTrailing !== null)
                    <dock:icon :name="$iconTrailing" />
                @endif
                @if ($square)
                    {{ \App\View\Components\Dock\Tooltip::bubble(null, $label) }}
                @endif
            </{{ $tag() }}>
            BLADE;
    }

    /**
     * The expression of the button's `wire:click`, with any modifier.
     *
     * Blade escapes bound and echoed attribute values before they reach the
     * component, and merge() escapes the defaults again, so the expression is
     * decoded here: otherwise `stop('shop')` would end up as `stop(&amp;#039;…`.
     */
    private function clickAction(): ?string
    {
        if ($this->attributes === null) {
            return null;
        }

        $action = $this->attributes->whereStartsWith('wire:click')->first();

        if (! is_string($action) || $action === '') {
            return null;
        }

        return htmlspecialchars_decode($action, ENT_QUOTES);
    }
}
