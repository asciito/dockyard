<?php

/*
 * The interface is in Spanish and English: every text it shows is an English
 * key of lang/es.json, as Laravel does. These tests find the keys in the code
 * and fail on one without its Spanish translation, on a translation nothing
 * uses and on a view that writes visible text by hand.
 * How to add a text or a language: docs/guias/traducciones.md.
 */

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Settings;
use App\Livewire\Addons\Create as AddonsCreate;
use App\Livewire\Addons\Manage;
use App\Livewire\Addons\Manage\Databases;
use App\Livewire\Projects\Create as ProjectsCreate;
use App\Livewire\Projects\Show\Activity;
use App\Livewire\Projects\Show\Caddy;
use App\Livewire\Projects\Show\Compose;
use App\Livewire\Projects\Show\Overview;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Words a view may write as they are: names that are the same in every
 * language.
 */
const UNTRANSLATED_WORDS = ['Dockyard', 'Docker', 'HTTPS', 'HTTP', 'TablePlus', 'SMTP', 'S3', 'URL', 'CLI', 'CA', 'PID', 'localhost', 'Español', 'English'];

/*
 * Views that show the design system with sample data (projects, services,
 * paths) instead of texts of the interface: the gallery and its sections.
 */
const SAMPLE_VIEWS = ['livewire/gallery.blade.php', 'livewire/gallery/'];

test('every text the interface shows has its spanish translation', function () {
    $missing = array_values(array_diff(translationKeys(), array_keys(spanishTranslations())));

    expect($missing)->toBe([]);
});

test('no spanish translation is left without a text that uses it', function () {
    $unused = array_values(array_diff(array_keys(spanishTranslations()), translationKeys()));

    expect($unused)->toBe([]);
});

test('a translation keeps the placeholders of its text', function () {
    $mismatched = [];

    foreach (spanishTranslations() as $key => $value) {
        if (placeholdersOf($key) !== placeholdersOf($value)) {
            $mismatched[] = $key;
        }
    }

    expect($mismatched)->toBe([]);
});

test('a view writes no visible text outside __()', function () {
    $violations = [];

    foreach (viewsWithoutSamples() as $path) {
        foreach (handWrittenTexts(Blade::compileString(file_get_contents(resource_path("views/{$path}")))) as $text) {
            $violations[] = "{$path} — {$text}";
        }
    }

    expect($violations)->toBe([]);
});

test('the ellipsis of a running operation goes through the translator', function () {
    $joined = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        if (preg_match('/labelText\([^)]*\)\s*\.\s*\'…\'/', file_get_contents($file->getPathname())) === 1) {
            $joined[] = $file->getRelativePathname();
        }
    }

    expect($joined)->toBe([]);
});

test('each screen shows no text of the other language', function (string $locale, Closure $render) {
    $this->fakeDocker(['shop' => ['web' => 'running']]);
    Http::fake();
    $this->linked('shop');
    app(Dockyard::class)->createAddon(AddonType::Redis);
    app(Dockyard::class)->createAddon(AddonType::MySql);
    app(Settings::class)->update(['locale' => $locale]);
    app()->setLocale($locale);

    $text = visibleText($render());
    $other = $locale === 'en' ? array_values(spanishTranslations()) : array_keys(spanishTranslations());

    expect(array_values(array_filter(longSentences($other), fn (string $sentence) => str_contains($text, $sentence))))->toBe([]);
})->with(['en', 'es'])->with([
    'Proyectos' => fn () => test()->get(route('projects.index'))->assertOk()->getContent(),
    'detalle de un proyecto' => fn () => test()->get(route('projects.show', 'shop'))->assertOk()->getContent(),
    'detalle: General' => fn () => Livewire::test(Overview::class, ['slug' => 'shop'])->html(),
    'detalle: Compose' => fn () => Livewire::test(Compose::class, ['slug' => 'shop'])->html(),
    'detalle: Actividad' => fn () => Livewire::test(Activity::class, ['slug' => 'shop'])->html(),
    'detalle: Caddy' => fn () => Livewire::test(Caddy::class, ['slug' => 'shop'])->html(),
    'agregar un proyecto' => fn () => Livewire::test(ProjectsCreate::class)->call('open')->html(),
    'Complementos' => fn () => test()->get(route('addons.index'))->assertOk()->getContent(),
    'agregar un complemento' => fn () => Livewire::test(AddonsCreate::class)->call('open')->html(),
    'panel de un complemento' => fn () => Livewire::test(Manage::class, ['addon' => 'redis'])->html(),
    'panel: Bases de datos' => fn () => Livewire::test(Databases::class, ['addon' => 'mysql', 'client' => 'TablePlus'])->html(),
    'Ajustes' => fn () => test()->get(route('settings'))->assertOk()->getContent(),
    'barra de menús' => fn () => test()->get(route('menubar'))->assertOk()->getContent(),
]);

/**
 * Every Blade view relative to resources/views, but the sample ones. Never
 * empty: a walk that finds nothing would make the rule pass unchecked.
 *
 * @return list<string>
 */
function viewsWithoutSamples(): array
{
    $files = Finder::create()->files()->in(resource_path('views'))->name('*.blade.php')->sortByName();

    $paths = array_values(array_filter(
        array_map(fn (SplFileInfo $file) => str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname()), iterator_to_array($files, false)),
        fn (string $path) => ! Str::startsWith($path, SAMPLE_VIEWS),
    ));

    expect($paths)->not->toBeEmpty();

    return $paths;
}

/**
 * @return array<string, string>
 */
function spanishTranslations(): array
{
    return json_decode(file_get_contents(lang_path('es.json')), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Every text the interface translates: the literal first argument of
 * `__()`, `trans_choice()` and the domain's messages (`Message`,
 * `DockyardException`, `commandFailed()`) in app/ and in the compiled views,
 * the operation labels, the add-on catalogue and the [[texts]] of the
 * router's error pages.
 *
 * @return list<string>
 */
function translationKeys(): array
{
    $keys = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        $php = file_get_contents($file->getPathname());
        array_push($keys, ...translatedLiterals($php));

        // Blade written inside a PHP string, as in an inline component view.
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", $php, $inline);
        array_push($keys, ...array_map(fn (string $key) => literalValue("'{$key}'"), $inline[1]));
    }

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
        array_push($keys, ...translatedLiterals(Blade::compileString(file_get_contents($file->getPathname()))));
    }

    array_push($keys, ...allLiterals(file_get_contents(app_path('Dockyard/Operations/OperationLabel.php'))));

    foreach (AddonType::cases() as $type) {
        array_push($keys, $type->description(), $type->versionHint(), ...array_values($type->portLabels()), ...array_values($type->credentialFields()));
    }

    foreach (glob(resource_path('router/errors/*.html')) as $page) {
        preg_match_all('/\[\[(.+?)\]\]/s', file_get_contents($page), $texts);
        array_push($keys, ...$texts[1]);
    }

    // Message::raw() carries text that is never translated.
    $keys = array_diff($keys, [':text']);

    return array_values(array_unique($keys));
}

/**
 * The string literals passed first to a translating call in $php.
 *
 * @return list<string>
 */
function translatedLiterals(string $php): array
{
    $calls = ['__', 'trans_choice', 'Message', 'DockyardException', 'commandFailed', 'sentence'];
    $tokens = array_values(array_filter(PhpToken::tokenize($php), fn (PhpToken $token) => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
    $literals = [];

    foreach ($tokens as $i => $token) {
        if ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && in_array(ltrim($token->text, '\\'), $calls, true)
            && ($tokens[$i + 1]->text ?? null) === '('
            && ($tokens[$i + 2] ?? null)?->is(T_CONSTANT_ENCAPSED_STRING)) {
            $literals[] = literalValue($tokens[$i + 2]->text);
        }
    }

    return $literals;
}

/**
 * Every string literal in $php that is not empty nor an array key, which
 * for OperationLabel are its labels and the phrases of their outcomes.
 *
 * @return list<string>
 */
function allLiterals(string $php): array
{
    $tokens = array_values(array_filter(PhpToken::tokenize($php), fn (PhpToken $token) => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
    $literals = [];

    foreach ($tokens as $i => $token) {
        if ($token->is(T_CONSTANT_ENCAPSED_STRING) && ! ($tokens[$i + 1] ?? null)?->is(T_DOUBLE_ARROW) && literalValue($token->text) !== '') {
            $literals[] = literalValue($token->text);
        }
    }

    return $literals;
}

/**
 * The value of a quoted PHP literal without variables.
 */
function literalValue(string $literal): string
{
    $inner = substr($literal, 1, -1);

    return $literal[0] === "'" ? strtr($inner, ["\\'" => "'", '\\\\' => '\\']) : stripcslashes($inner);
}

/**
 * @return list<string>
 */
function placeholdersOf(string $text): array
{
    preg_match_all('/:([a-z_]+)/', $text, $matches);
    $names = array_unique($matches[1]);
    sort($names);

    return $names;
}

/**
 * Text a compiled view writes as it is: the words of its HTML, the static
 * attributes people read (label, title, aria-label, placeholder, alt…) of
 * its HTML elements and of its components. What PHP prints is left out, and
 * so are names that do not change with the language, numbers and symbols.
 *
 * @return list<string>
 */
function handWrittenTexts(string $compiled): array
{
    $readable = 'label|title|aria-label|placeholder|alt|description|heading|summary|empty|confirm|cancel|text';
    $tokens = PhpToken::tokenize($compiled);
    $texts = [];
    $html = '';

    foreach ($tokens as $token) {
        // PHP code becomes a space, so the HTML around it keeps its shape.
        $html .= $token->is(T_INLINE_HTML) ? $token->text : ' ';
    }

    $html = preg_replace(['/<!--.*?-->/s', '/<(script|style)\b.*?<\/\1>/s'], '', $html);
    preg_match_all("/\\s(?:{$readable})=\"([^\"]*)\"/", $html, $attributes);
    array_push($texts, ...$attributes[1]);
    array_push($texts, ...preg_split('/\n/', preg_replace('/<[^>]*>/s', "\n", $html)));

    $code = array_values(array_filter($tokens, fn (PhpToken $token) => ! $token->is([T_WHITESPACE, T_INLINE_HTML])));

    foreach ($code as $i => $token) {
        if ($token->is(T_CONSTANT_ENCAPSED_STRING) && preg_match("/^'(?:{$readable})'$/", $token->text)
            && ($code[$i + 1] ?? null)?->is(T_DOUBLE_ARROW) && ($code[$i + 2] ?? null)?->is(T_CONSTANT_ENCAPSED_STRING)) {
            $texts[] = literalValue($code[$i + 2]->text);
        }
    }

    return array_values(array_filter(array_map('trim', $texts), function (string $text) {
        // A class or an identifier (text-title, user-check) is not text.
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)+$/', $text) === 1) {
            return false;
        }

        $words = preg_replace('/(?<!\p{L})(?:'.implode('|', UNTRANSLATED_WORDS).')(?!\p{L})/u', '', $text);

        return preg_match('/\p{L}{2,}/u', $words) === 1;
    }));
}

/**
 * What a person reads in $html: its text and the attributes the screen
 * reader says, one space between words.
 */
function visibleText(string $html): string
{
    $html = preg_replace('/<(script|style)\b.*?<\/\1>/s', ' ', $html);
    preg_match_all('/\s(?:aria-label|title|placeholder|alt)="([^"]*)"/', $html, $attributes);

    $text = strip_tags(str_replace('<', ' <', $html)).' '.implode(' ', $attributes[1]);

    return preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
}

/**
 * The sentences of $texts that cannot pass for a name or a word of the
 * other language: three words or more, without placeholders, markup or
 * plural choices.
 *
 * @param  list<string>  $texts
 * @return list<string>
 */
function longSentences(array $texts): array
{
    $spanish = spanishTranslations();

    return array_values(array_filter($texts, fn (string $text) => preg_match('/[:<|{]/', $text) === 0
        && str_word_count($text) >= 3
        && ($spanish[$text] ?? array_search($text, $spanish, true)) !== $text));
}
