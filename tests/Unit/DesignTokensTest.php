<?php

/*
 * resources/css/tokens.css (what the code uses) and docs/diseno/fundamentos.md
 * (what people read) both mirror the design system in Claude Design. These
 * tests keep them in step, keep the documented colour pairs at WCAG AA and
 * keep hover visible on every surface.
 */

test('every design token in tokens.css is documented in fundamentos.md', function () {
    $undocumented = array_diff(cssTokenNames(), documentedTokenNames());

    expect(array_values($undocumented))->toBe([]);
});

test('every documented design token is declared in tokens.css', function () {
    $documented = array_filter(documentedTokenNames(), fn (string $name) => ! str_starts_with($name, 'space-'));

    expect(array_values(array_diff($documented, cssTokenNames())))->toBe([]);
});

test('each documented spacing step is its number times the 4px base', function () {
    preg_match('/--spacing:\s*(\d+)px;/', designFile('resources/css/tokens.css'), $base);

    foreach (documentedTokenRows() as [$name, $value]) {
        if (str_starts_with($name, 'space-')) {
            $step = (float) substr($name, strlen('space-'));

            expect($value)->toBe(($step * (int) $base[1]).'px', $name);
        }
    }
});

test('each documented colour pair meets its contrast minimum in both themes', function () {
    $colours = cssColours();

    foreach (documentedContrastPairs() as [$foreground, $background, $minimum]) {
        foreach (['light', 'dark'] as $theme) {
            $ratio = contrastRatio($colours[$theme][$foreground], $colours[$theme][$background]);

            expect($ratio)->toBeGreaterThanOrEqual($minimum, "{$foreground} on {$background} ({$theme})");
        }
    }
});

test('the accent is the same in both themes', function () {
    $colours = cssColours();

    expect($colours['dark']['accent'])->toBe($colours['light']['accent']);
});

test('hover stands apart from every surface it is painted on in both themes', function () {
    $colours = cssColours();
    $rows = documentedTableRows(['Hover']);

    expect($rows)->not->toBeEmpty();

    foreach ($rows as [$hover, $surface, $minimum]) {
        foreach (['light', 'dark'] as $theme) {
            $ratio = contrastRatio($colours[$theme][$hover], $colours[$theme][$surface]);

            expect($ratio)->toBeGreaterThanOrEqual(contrastMinimum($minimum), "{$hover} on {$surface} ({$theme})");
        }
    }
});

function designFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

/**
 * Token names declared in tokens.css, without the Tailwind namespace.
 *
 * Skipped: Tailwind's per-style modifiers (--text-body--line-height), the
 * spacing base and the --themed-* variables that make shadows follow the theme.
 *
 * @return list<string>
 */
function cssTokenNames(): array
{
    preg_match_all('/^\s*--([a-z0-9-]+):/m', designFile('resources/css/tokens.css'), $matches);

    $names = [];

    foreach ($matches[1] as $variable) {
        if (str_contains($variable, '--') || $variable === 'spacing' || str_starts_with($variable, 'themed-')) {
            continue;
        }

        $names[] = (string) preg_replace('/^(color|text|font|spacing)-/', '', $variable);
    }

    return array_values(array_unique($names));
}

/**
 * The first two cells of every row in the token tables of fundamentos.md:
 * the tables whose first column is "Token", "Estilo" or "Familia".
 *
 * @return list<array{0: string, 1: string}>
 */
function documentedTokenRows(): array
{
    return documentedTableRows(['Token', 'Estilo', 'Familia']);
}

/**
 * @return list<string>
 */
function documentedTokenNames(): array
{
    return array_values(array_unique(array_column(documentedTokenRows(), 0)));
}

/**
 * @return list<array{0: string, 1: string, 2: float}>
 */
function documentedContrastPairs(): array
{
    return array_map(
        fn (array $row) => [$row[0], $row[1], contrastMinimum($row[2])],
        documentedTableRows(['Primer plano']),
    );
}

/**
 * A minimum as fundamentos.md writes it ("4,5:1") as a number.
 */
function contrastMinimum(string $minimum): float
{
    return (float) str_replace(',', '.', (string) preg_replace('/:1$/', '', $minimum));
}

/**
 * Rows of the Markdown tables in fundamentos.md whose header starts with one
 * of the given titles. A row counts only if its first cell is a single token
 * in backticks; the backticks are removed from every cell.
 *
 * @param  list<string>  $headers
 * @return list<list<string>>
 */
function documentedTableRows(array $headers): array
{
    $rows = [];

    /** @var 'tokens'|'other'|null $table What the current table holds; null outside a table. */
    $table = null;

    foreach (explode("\n", designFile('docs/diseno/fundamentos.md')) as $line) {
        if (! str_starts_with($line, '|')) {
            $table = null;

            continue;
        }

        $cells = array_map('trim', explode('|', trim($line, '|')));

        if ($table === null) {
            $table = in_array($cells[0], $headers, true) ? 'tokens' : 'other';

            continue;
        }

        if ($table === 'tokens' && preg_match('/^`([^`]+)`$/', $cells[0])) {
            $rows[] = array_map(fn (string $cell) => trim($cell, '`'), $cells);
        }
    }

    return $rows;
}

/**
 * The colour values of tokens.css per theme: the light values from @theme
 * and the dark theme's overrides on top of them, with aliases resolved.
 *
 * @return array{light: array<string, string>, dark: array<string, string>}
 */
function cssColours(): array
{
    $css = designFile('resources/css/tokens.css');
    [$light, $dark] = explode('.dark {', $css, 2);

    $read = function (string $block): array {
        preg_match_all('/--color-([a-z-]+):\s*([^;]+);/', $block, $matches);

        return array_combine($matches[1], $matches[2]);
    };

    $themes = ['light' => $read($light)];
    $themes['dark'] = array_merge($themes['light'], $read($dark));

    foreach ($themes as $theme => $colours) {
        foreach ($colours as $name => $value) {
            if (preg_match('/^var\(--color-([a-z-]+)\)$/', $value, $alias)) {
                $themes[$theme][$name] = $colours[$alias[1]];
            }
        }
    }

    return $themes;
}

/**
 * WCAG 2 contrast ratio between two colours written as hex or oklch().
 */
function contrastRatio(string $first, string $second): float
{
    $lighter = max(relativeLuminance($first), relativeLuminance($second));
    $darker = min(relativeLuminance($first), relativeLuminance($second));

    return ($lighter + 0.05) / ($darker + 0.05);
}

/**
 * Relative luminance from linear sRGB, clamped to the sRGB gamut.
 */
function relativeLuminance(string $colour): float
{
    if (preg_match('/^#([0-9a-f]{6})$/i', $colour, $hex)) {
        $channels = array_map(function (int $offset) use ($hex): float {
            $value = hexdec(substr($hex[1], $offset, 2)) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, [0, 2, 4]);
    } elseif (preg_match('/^oklch\(([\d.]+) ([\d.]+) ([\d.]+)\)$/', $colour, $oklch)) {
        $channels = oklchToLinearSrgb((float) $oklch[1], (float) $oklch[2], (float) $oklch[3]);
    } else {
        throw new InvalidArgumentException("Unsupported colour: {$colour}");
    }

    $channels = array_map(fn (float $value) => max(0.0, min(1.0, $value)), $channels);

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

/**
 * OKLCH to linear sRGB, with the matrices from Björn Ottosson's OKLab definition.
 *
 * @return array{0: float, 1: float, 2: float}
 */
function oklchToLinearSrgb(float $lightness, float $chroma, float $hue): array
{
    $a = $chroma * cos(deg2rad($hue));
    $b = $chroma * sin(deg2rad($hue));

    $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

    return [
        4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
        -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
        -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
    ];
}
