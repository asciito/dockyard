<?php

namespace App\View;

use InvalidArgumentException;

/**
 * The colours of a monogram drawn on a brand colour (a framework from
 * ProjectDetector, an add-on from AddonType), following
 * docs/diseno/fundamentos.md#colores-de-marca-monogramas:
 *
 * 1. White text, when it reaches the WCAG AA minimum of 4.5:1.
 * 2. Otherwise, on a light colour, the ink of the light theme.
 * 3. Otherwise, white text on the colour darkened in OKLCH, keeping its
 *    hue, just enough to reach the minimum.
 */
final readonly class BrandColor
{
    /**
     * WCAG AA contrast for normal text.
     */
    public const MINIMUM_CONTRAST = 4.5;

    /**
     * The `ink` token of the light theme (resources/css/tokens.css). A monogram
     * keeps it in the dark theme too: it sits on the brand colour, not on the page.
     */
    public const INK = 'oklch(0.21 0.006 285.885)';

    private const INK_OKLCH = [0.21, 0.006, 285.885];

    private const WHITE = '#ffffff';

    /**
     * OKLCH lightness from which a colour that white text does not reach
     * gets ink text instead of being darkened.
     */
    private const LIGHT_COLOUR = 0.65;

    /**
     * How much OKLCH lightness each darkening step takes away.
     */
    private const DARKENING_STEP = 0.005;

    private function __construct(
        public string $background,
        public string $foreground,
    ) {}

    public static function fromHex(string $hex): self
    {
        $rgb = self::hexToRgb($hex);
        $background = self::rgbToHex($rgb);
        $luminance = self::luminance($rgb);

        if (self::contrast($luminance, 1.0) >= self::MINIMUM_CONTRAST) {
            return new self($background, self::WHITE);
        }

        if (self::isLight($rgb) && self::contrast($luminance, self::inkLuminance()) >= self::MINIMUM_CONTRAST) {
            return new self($background, self::INK);
        }

        return new self(self::rgbToHex(self::darkenForWhite($rgb)), self::WHITE);
    }

    /**
     * @param  array{float, float, float}  $rgb
     */
    private static function isLight(array $rgb): bool
    {
        [$lightness] = self::rgbToOklch($rgb);

        return $lightness >= self::LIGHT_COLOUR;
    }

    private static function inkLuminance(): float
    {
        return self::luminance(self::oklchToRgb(...self::INK_OKLCH));
    }

    /**
     * Lowers the lightness, keeping chroma and hue, until white text reaches
     * the minimum contrast. Colours outside sRGB are clipped at every step, so
     * the contrast is measured on the colour that is actually painted.
     *
     * @param  array{float, float, float}  $rgb
     * @return array{float, float, float}
     */
    private static function darkenForWhite(array $rgb): array
    {
        [$lightness, $chroma, $hue] = self::rgbToOklch($rgb);

        while ($lightness > 0) {
            $lightness = max(0.0, $lightness - self::DARKENING_STEP);
            $candidate = self::oklchToRgb($lightness, $chroma, $hue);

            if (self::contrast(self::luminance($candidate), 1.0) >= self::MINIMUM_CONTRAST) {
                return $candidate;
            }
        }

        return [0.0, 0.0, 0.0];
    }

    /**
     * @return array{float, float, float} sRGB channels from 0 to 1
     */
    private static function hexToRgb(string $hex): array
    {
        if (preg_match('/^#([0-9a-f]{6})\z/i', $hex, $match) !== 1) {
            throw new InvalidArgumentException("Invalid brand colour [{$hex}]. Use #rrggbb.");
        }

        $channels = array_map(hexdec(...), str_split($match[1], 2));

        return [$channels[0] / 255, $channels[1] / 255, $channels[2] / 255];
    }

    /**
     * @param  array{float, float, float}  $rgb
     */
    private static function rgbToHex(array $rgb): string
    {
        $bytes = array_map(fn (float $channel): string => sprintf('%02x', (int) round($channel * 255)), $rgb);

        return '#'.implode('', $bytes);
    }

    /**
     * WCAG relative luminance.
     *
     * @param  array{float, float, float}  $rgb
     */
    private static function luminance(array $rgb): float
    {
        [$red, $green, $blue] = array_map(self::toLinear(...), $rgb);

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    private static function contrast(float $first, float $second): float
    {
        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private static function toLinear(float $channel): float
    {
        if ($channel <= 0.04045) {
            return $channel / 12.92;
        }

        return (($channel + 0.055) / 1.055) ** 2.4;
    }

    private static function toGamma(float $channel): float
    {
        if ($channel <= 0.0031308) {
            return 12.92 * $channel;
        }

        return 1.055 * $channel ** (1 / 2.4) - 0.055;
    }

    /**
     * sRGB to OKLCH, with Björn Ottosson's OKLab matrices.
     *
     * @param  array{float, float, float}  $rgb
     * @return array{float, float, float} lightness, chroma, hue in degrees
     */
    private static function rgbToOklch(array $rgb): array
    {
        [$red, $green, $blue] = array_map(self::toLinear(...), $rgb);

        $long = (0.4122214708 * $red + 0.5363325363 * $green + 0.0514459929 * $blue) ** (1 / 3);
        $medium = (0.2119034982 * $red + 0.6806995451 * $green + 0.1073969566 * $blue) ** (1 / 3);
        $short = (0.0883024619 * $red + 0.2817188376 * $green + 0.6299787005 * $blue) ** (1 / 3);

        $lightness = 0.2104542553 * $long + 0.7936177850 * $medium - 0.0040720468 * $short;
        $a = 1.9779984951 * $long - 2.4285922050 * $medium + 0.4505937099 * $short;
        $b = 0.0259040371 * $long + 0.7827717662 * $medium - 0.8086757660 * $short;

        return [$lightness, sqrt($a ** 2 + $b ** 2), rad2deg(atan2($b, $a))];
    }

    /**
     * OKLCH to sRGB, clipped to the sRGB gamut.
     *
     * @return array{float, float, float}
     */
    private static function oklchToRgb(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));

        $long = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $medium = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $short = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        $linear = [
            4.0767416621 * $long - 3.3077115913 * $medium + 0.2309699292 * $short,
            -1.2684380046 * $long + 2.6097574011 * $medium - 0.3413193965 * $short,
            -0.0041960863 * $long - 0.7034186147 * $medium + 1.7076147010 * $short,
        ];

        return array_map(fn (float $channel): float => self::toGamma(min(1.0, max(0.0, $channel))), $linear);
    }
}
