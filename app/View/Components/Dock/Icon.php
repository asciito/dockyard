<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * An inline SVG icon from the local Heroicons set (resources/icons), which
 * only holds the icons the app uses: there is no network or icon package
 * at run time. `loading` is a spinner that stands still with reduced motion.
 *
 * Without a label the icon is decorative and hidden from assistive
 * technology; with one it is an image with that name.
 */
class Icon extends Component
{
    /**
     * Heroicons folder and size utility for each variant.
     */
    private const VARIANTS = [
        'micro' => ['folder' => 'micro', 'size' => 'size-icon-micro'],
        'mini' => ['folder' => 'mini', 'size' => 'size-icon-sm'],
        'outline' => ['folder' => 'outline', 'size' => 'size-icon-md'],
    ];

    /**
     * Attributes of the source files that the component sets itself.
     */
    private const DROPPED_ATTRIBUTES = ['aria-hidden', 'data-slot', 'class'];

    /**
     * Parsed files, so an icon repeated in a list is read from disk once.
     *
     * @var array<string, array{attributes: array<string, string>, body: string}>
     */
    private static array $parsed = [];

    public string $name;

    public function __construct(
        ?string $name = null,
        public string $variant = 'micro',
        public ?string $label = null,
    ) {
        $this->name = $name = RequiredProp::of('An icon', 'name', $name);

        // The name becomes part of a file path: only Heroicons-style names get there.
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*\z/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid icon name [{$name}].");
        }

        if (! array_key_exists($variant, self::VARIANTS)) {
            throw new InvalidArgumentException("Unknown icon variant [{$variant}]. Use micro, mini or outline.");
        }
    }

    /**
     * Attributes of the <svg> element: the file's own (viewBox, fill, stroke…)
     * and the accessible name or the decorative marker.
     *
     * @return array<string, string>
     */
    public function svgAttributes(): array
    {
        $attributes = $this->svg()['attributes'];
        $attributes['data-icon'] = $this->name;

        if ($this->label === null) {
            $attributes['aria-hidden'] = 'true';
        } else {
            $attributes['role'] = 'img';
            $attributes['aria-label'] = $this->label;
        }

        return $attributes;
    }

    public function body(): string
    {
        return $this->svg()['body'];
    }

    public function classes(): string
    {
        $classes = 'shrink-0 '.self::VARIANTS[$this->variant]['size'];

        if ($this->name === 'loading') {
            $classes .= ' animate-spin motion-reduce:animate-none';
        }

        return $classes;
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <svg {{ $attributes->merge($svgAttributes())->class($classes()) }}>{!! $body() !!}</svg>
            BLADE;
    }

    /**
     * @return array{attributes: array<string, string>, body: string}
     */
    private function svg(): array
    {
        $path = $this->path();

        return self::$parsed[$path] ??= $this->parse($path);
    }

    private function path(): string
    {
        if ($this->name === 'loading') {
            return resource_path('icons/loading.svg');
        }

        $folder = self::VARIANTS[$this->variant]['folder'];
        $path = resource_path("icons/heroicons/{$folder}/{$this->name}.svg");

        if (! is_file($path)) {
            throw new InvalidArgumentException(
                "Unknown icon [{$this->name}]. Add its SVG from Heroicons to resources/icons/heroicons/{micro,mini,outline}."
            );
        }

        return $path;
    }

    /**
     * Splits an SVG file into the attributes of its root element and its content.
     *
     * @return array{attributes: array<string, string>, body: string}
     */
    private function parse(string $path): array
    {
        $contents = trim(file_get_contents($path));

        if (preg_match('/^<svg\b([^>]*)>(.*)<\/svg>$/s', $contents, $svg) !== 1) {
            throw new InvalidArgumentException("The icon file [{$path}] is not a single <svg> element.");
        }

        preg_match_all('/([\w:-]+)="([^"]*)"/', $svg[1], $pairs, PREG_SET_ORDER);

        $attributes = [];
        foreach ($pairs as [, $attribute, $value]) {
            if (! in_array($attribute, self::DROPPED_ATTRIBUTES, true)) {
                $attributes[$attribute] = $value;
            }
        }

        return ['attributes' => $attributes, 'body' => trim($svg[2])];
    }
}
