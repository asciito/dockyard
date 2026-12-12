<?php

namespace App\View\Components\Dock;

use App\Dockyard\Detection\Language;
use App\View\BrandColor;
use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * The initials of a framework or an add-on on its brand colour. BrandColor
 * picks the text colour and, if needed, darkens the background so the
 * initials keep AA contrast.
 *
 * It is an image named after the framework, unless `decorative` says that
 * the name is already written next to it. `neutral` paints it grey instead,
 * for something that has no brand yet (a project or add-on being added).
 */
class Monogram extends Component
{
    /**
     * Size and radius of each size.
     */
    private const SIZES = [
        'sm' => 'size-monogram-sm rounded-md',
        'md' => 'size-monogram-md rounded-lg',
        'lg' => 'size-monogram-lg rounded-xl',
    ];

    public BrandColor $colours;

    public string $color;

    public string $initials;

    public string $label;

    public function __construct(
        ?string $color = null,
        ?string $initials = null,
        ?string $label = null,
        public string $size = 'md',
        public bool $decorative = false,
        bool $neutral = false,
    ) {
        $this->color = $color = $neutral ? Language::NeutralColor : RequiredProp::of('A monogram', 'color', $color);
        $this->initials = $initials = RequiredProp::of('A monogram', 'initials', $initials);
        $this->label = RequiredProp::of('A monogram', 'label', $label);

        if (! array_key_exists($size, self::SIZES)) {
            throw new InvalidArgumentException("Unknown monogram size [{$size}]. Use sm, md or lg.");
        }

        $length = mb_strlen($initials);

        if ($length < 1 || $length > 3) {
            throw new InvalidArgumentException("A monogram shows one to three letters, not [{$initials}].");
        }

        $this->colours = BrandColor::fromHex($color);
    }

    /**
     * The colours and the accessible name, or the decorative marker.
     *
     * @return array<string, string>
     */
    public function elementAttributes(): array
    {
        $attributes = ['style' => "background-color: {$this->colours->background}; color: {$this->colours->foreground}"];

        if ($this->decorative) {
            $attributes['aria-hidden'] = 'true';
        } else {
            $attributes['role'] = 'img';
            $attributes['aria-label'] = $this->label;
        }

        return $attributes;
    }

    public function classes(): string
    {
        return 'grid shrink-0 place-items-center text-micro shadow-xs inset-ring inset-ring-black/10 '.self::SIZES[$this->size];
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <div {{ $attributes->merge($elementAttributes())->class($classes()) }}>{{ $initials }}</div>
            BLADE;
    }
}
