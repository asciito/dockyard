<?php

use App\Dockyard\Support\Message;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesProjects;
use Tests\Support\Screenshots\ScreenshotTestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test case
|--------------------------------------------------------------------------
|
| Feature tests run on Tests\TestCase, which isolates the Dockyard home and
| blocks real processes and HTTP requests. Unit tests use the bare PHPUnit
| test case and never boot the application; they can still create project
| folders on disk with CreatesProjects.
|
*/

pest()->extend(TestCase::class)->in('Feature');

// Browser tests need the real styles and scripts (npm run build): contrast
// and the Alpine components depend on them.
pest()->extend(TestCase::class)->beforeEach(fn () => $this->withVite())->in('Browser');

pest()->extend(ScreenshotTestCase::class)->in('Screenshots');

pest()->use(CreatesProjects::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Test impact analysis
|--------------------------------------------------------------------------
|
| `composer test:tia` re-runs only the tests affected by local changes. Pest
| tracks PHP through the coverage driver; these files are read from disk at
| run time, so it cannot see who uses them and they are mapped by hand.
|
*/

pest()->tia()->watch([
    'stubs/**' => 'tests/Feature',
    'stubs/compose/**' => 'tests/Unit/Dockyard/Compose',
    'resources/router/**' => 'tests/Feature',
    'resources/shell/**' => 'tests/Feature',
    'config/dockyard.php' => 'tests/Feature',
    'resources/views/dock/**' => 'tests/Feature/Dock',
    'resources/views/livewire/**' => 'tests/Feature/Livewire',
    'resources/views/**' => 'tests/Feature/ViewsTest.php',
    'resources/views/**/*.blade.php' => 'tests/Feature/TranslationsTest.php',
    'resources/js/**' => 'tests/Browser',
    'resources/css/**' => 'tests/Browser',
    'lang/**' => 'tests/Browser',
    'lang/*.json' => 'tests/Feature/TranslationsTest.php',
    'resources/icons/**' => 'tests/Feature/Dock',
    'resources/images/logo-small.png' => 'tests/Feature/Dock',
    'resources/css/tokens.css' => 'tests/Unit/DesignTokensTest.php',
    'docs/diseno/fundamentos.md' => 'tests/Unit/DesignTokensTest.php',
    'docs/**' => 'tests/Unit/Documentation',
    '*.md' => 'tests/Unit/Documentation',
    '.ai/**' => 'tests/Unit/Documentation',
    '.githooks/commit-msg' => 'tests/Unit/Githooks',
]);

/*
|--------------------------------------------------------------------------
| Browser tests
|--------------------------------------------------------------------------
|
| The accessibility check fails on issues of moderate impact or worse
| (docs/diseno/accesibilidad.md#como-se-prueba).
|
*/

const ACCESSIBILITY_LEVEL = 2;

/**
 * A screen of the app in a real browser, in the light or the dark appearance.
 *
 * @param  array<string, mixed>  $parameters
 */
function screen(string $route, array $parameters, string $appearance): mixed
{
    $page = visit(route($route, $parameters));

    return $appearance === 'dark' ? $page->inDarkMode() : $page;
}

/**
 * The component gallery in a real browser, in the light or the dark appearance.
 */
function gallery(string $appearance): mixed
{
    return screen('gallery', [], $appearance);
}

/**
 * A JavaScript expression that waits up to $seconds for the condition to hold, and gives whether it did.
 */
function eventually(string $condition, int $seconds = 2): string
{
    $limit = $seconds * 1000;

    return "new Promise((resolve) => { const start = Date.now(); const check = () => (({$condition}) || Date.now() - start > {$limit}) ? resolve({$condition}) : requestAnimationFrame(check); check(); })";
}

/**
 * A JavaScript expression that is true when no container clips the focus
 * ring (`focus-ring`: 2 px, 2 px away) of the element of $selector.
 */
function showsItsWholeFocusRing(string $selector): string
{
    return '(() => { const element = document.querySelector('.json_encode($selector).'); const ring = element.getBoundingClientRect(); '
        .'for (let box = element.parentElement; box !== null; box = box.parentElement) { '
        .'if (getComputedStyle(box).overflowX === "visible") { continue; } '
        .'const clip = box.getBoundingClientRect(); '
        .'if (ring.left - 4 < clip.left || ring.right + 4 > clip.right || ring.bottom + 4 > clip.bottom) { return false; } } '
        .'return true; })()';
}

/**
 * Messages as the CLI and the logs read them.
 *
 * @param  list<Message>  $messages
 * @return list<string>
 */
function inEnglish(array $messages): array
{
    return array_map(fn (Message $message) => $message->english(), $messages);
}

/**
 * Render $template with Blade, given $data, and parse it as the browser
 * would: a fragment goes in the body of an HTML document.
 *
 * @param  array<string, mixed>  $data
 */
function renderDock(string $template, array $data = []): HTMLDocument
{
    $html = Blade::render($template, $data);

    if (! str_starts_with(ltrim($html), '<!DOCTYPE')) {
        $html = '<!DOCTYPE html><body>'.$html;
    }

    return HTMLDocument::createFromString($html, LIBXML_NOERROR);
}

/**
 * Bring a browser page to rest, so contrast is measured on the final colours. What was just
 * shown gets two frames to start its entrance (a modal fades in, a toast slides in), and every
 * animation that ends jumps to its end: waiting for them would take as long as the longest one
 * on the page, like the three seconds of waves around a running state dot. Endless animations,
 * like a skeleton's shimmer, are left running.
 */
function settled(mixed $page): mixed
{
    $page->script(<<<'JS'
        (async () => {
            const frame = () => new Promise((resolve) => requestAnimationFrame(resolve));

            await frame();
            await frame();

            document.getAnimations()
                .filter((animation) => animation.effect?.getComputedTiming().iterations !== Infinity)
                .forEach((animation) => animation.finish());
        })()
        JS);

    return $page;
}

/**
 * The user's docker config with $current as the context in use, pointing
 * at $endpoint.
 */
function userDockerContext(string $userHome, string $current, string $endpoint): void
{
    File::ensureDirectoryExists("{$userHome}/.docker/contexts/meta/".hash('sha256', $current));
    file_put_contents("{$userHome}/.docker/config.json", json_encode(['currentContext' => $current]));
    file_put_contents("{$userHome}/.docker/contexts/meta/".hash('sha256', $current).'/meta.json', json_encode([
        'Name' => $current,
        'Endpoints' => ['docker' => ['Host' => $endpoint]],
    ]));
}

/**
 * A Colima of the user's, profile $profile, with $config as its colima.yaml.
 */
function userColima(string $userHome, string $profile, string $config): string
{
    File::ensureDirectoryExists("{$userHome}/.colima/{$profile}");
    file_put_contents("{$userHome}/.colima/{$profile}/colima.yaml", $config);

    return "unix://{$userHome}/.colima/{$profile}/docker.sock";
}

/**
 * Homebrew installed in the test prefix, with $formulae already in its Cellar.
 *
 * @param  list<string>  $formulae
 */
function installHomebrew(string $prefix, array $formulae = []): void
{
    File::ensureDirectoryExists($prefix.'/bin');
    file_put_contents($prefix.'/bin/brew', "#!/bin/sh\n");
    chmod($prefix.'/bin/brew', 0755);

    foreach ($formulae as $formula) {
        File::ensureDirectoryExists("{$prefix}/Cellar/{$formula}");
    }
}

/**
 * A docker CLI where Dockyard is configured to find it. It does nothing:
 * the tests fake what it would answer.
 */
function installDockerCli(string $binary): void
{
    File::ensureDirectoryExists(dirname($binary));
    file_put_contents($binary, "#!/bin/sh\nexit 1\n");
    chmod($binary, 0755);
}
