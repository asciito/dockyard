<?php

use Tests\Support\Markdown;

/*
 * The documentation is written in Spanish and translated into English, page
 * by page. These tests keep both languages the same documentation: every
 * page has its pair, and a pair has the same headings, images, code blocks,
 * diagrams, table rows and glossary terms. The words are checked by people.
 */

/**
 * Every Spanish page and its English pair. docs/en/README.md is the pair of
 * both the root README.md and the docs index.
 */
const DOCUMENTATION_PAIRS = [
    'README.md' => 'docs/en/README.md',
    'docs/README.md' => 'docs/en/README.md',
    'CONTRIBUTING.md' => 'docs/en/CONTRIBUTING.md',
    'SECURITY.md' => 'docs/en/SECURITY.md',
    'docs/glosario.md' => 'docs/en/glossary.md',
    'docs/manual/README.md' => 'docs/en/manual/README.md',
    'docs/manual/instalacion.md' => 'docs/en/manual/installation.md',
    'docs/manual/primer-uso.md' => 'docs/en/manual/first-run.md',
    'docs/manual/docker.md' => 'docs/en/manual/docker.md',
    'docs/manual/proyectos.md' => 'docs/en/manual/projects.md',
    'docs/manual/https-y-dominios.md' => 'docs/en/manual/https-and-domains.md',
    'docs/manual/complementos.md' => 'docs/en/manual/add-ons.md',
    'docs/manual/cli.md' => 'docs/en/manual/cli.md',
    'docs/manual/ajustes.md' => 'docs/en/manual/settings.md',
    'docs/manual/personalizacion.md' => 'docs/en/manual/customization.md',
    'docs/manual/datos-y-respaldo.md' => 'docs/en/manual/data-and-backup.md',
    'docs/manual/uso-diario.md' => 'docs/en/manual/everyday-use.md',
    'docs/manual/solucion-de-problemas.md' => 'docs/en/manual/troubleshooting.md',
    'docs/manual/seguridad.md' => 'docs/en/manual/security.md',
    'docs/arquitectura/README.md' => 'docs/en/architecture/README.md',
    'docs/arquitectura/vision-general.md' => 'docs/en/architecture/overview.md',
    'docs/arquitectura/proyectos.md' => 'docs/en/architecture/projects.md',
    'docs/arquitectura/router.md' => 'docs/en/architecture/router.md',
    'docs/arquitectura/compose.md' => 'docs/en/architecture/compose.md',
    'docs/arquitectura/https.md' => 'docs/en/architecture/https.md',
    'docs/arquitectura/dns.md' => 'docs/en/architecture/dns.md',
    'docs/arquitectura/complementos.md' => 'docs/en/architecture/add-ons.md',
    'docs/arquitectura/miniaturas.md' => 'docs/en/architecture/thumbnails.md',
    'docs/arquitectura/operaciones.md' => 'docs/en/architecture/operations.md',
    'docs/arquitectura/ciclo-de-vida.md' => 'docs/en/architecture/lifecycle.md',
    'docs/arquitectura/cli.md' => 'docs/en/architecture/cli.md',
    'docs/arquitectura/interfaz.md' => 'docs/en/architecture/interface.md',
    'docs/arquitectura/persistencia.md' => 'docs/en/architecture/persistence.md',
    'docs/arquitectura/entorno-de-contenedores.md' => 'docs/en/architecture/container-environment.md',
    'docs/diseno/README.md' => 'docs/en/design/README.md',
    'docs/diseno/fundamentos.md' => 'docs/en/design/foundations.md',
    'docs/diseno/componentes.md' => 'docs/en/design/components.md',
    'docs/diseno/patrones.md' => 'docs/en/design/patterns.md',
    'docs/diseno/accesibilidad.md' => 'docs/en/design/accessibility.md',
    'docs/diseno/contenido.md' => 'docs/en/design/content.md',
    'docs/guias/README.md' => 'docs/en/guides/README.md',
    'docs/guias/desarrollo.md' => 'docs/en/guides/development.md',
    'docs/guias/pruebas.md' => 'docs/en/guides/testing.md',
    'docs/guias/estilo-de-codigo.md' => 'docs/en/guides/code-style.md',
    'docs/guias/traducciones.md' => 'docs/en/guides/translations.md',
    'docs/guias/empaquetado.md' => 'docs/en/guides/packaging.md',
];

/**
 * The pairs of one Spanish page and one English page, by Spanish page.
 */
$pagesWithOnePair = fn (): array => collect(DOCUMENTATION_PAIRS)
    ->reject(fn (string $english) => $english === 'docs/en/README.md')
    ->map(fn (string $english, string $spanish) => [$spanish, $english])
    ->all();

test('every page of the documentation has its pair in the other language', function () {
    $spanish = array_map(Markdown::relative(...), [
        ...array_filter(Markdown::filesIn('docs', 'md'), fn (string $file) => ! str_starts_with(Markdown::relative($file), 'docs/en/')),
        ...array_map(fn (string $name) => Markdown::root().'/'.$name, ['README.md', 'CONTRIBUTING.md', 'SECURITY.md']),
    ]);
    $english = array_map(Markdown::relative(...), Markdown::filesIn('docs/en', 'md'));

    expect(array_values(array_diff($spanish, array_keys(DOCUMENTATION_PAIRS))))->toBe([], 'Spanish pages without an English pair in DOCUMENTATION_PAIRS')
        ->and(array_values(array_diff($english, DOCUMENTATION_PAIRS)))->toBe([], 'English pages that are the pair of no Spanish page')
        ->and(array_values(array_filter(
            [...array_keys(DOCUMENTATION_PAIRS), ...DOCUMENTATION_PAIRS],
            fn (string $page) => ! is_file(Markdown::root().'/'.$page),
        )))->toBe([], 'Pages of DOCUMENTATION_PAIRS that do not exist');
});

test('every index and root guide links to its pair', function () {
    $missing = [];

    foreach (DOCUMENTATION_PAIRS as $spanish => $english) {
        if (basename($spanish) !== 'README.md' && str_contains($spanish, '/')) {
            continue;
        }

        $root = Markdown::root();
        $linksTo = fn (string $from, string $to) => in_array("{$root}/{$to}", array_column(Markdown::links("{$root}/{$from}"), 'target'), true);

        if (! $linksTo($spanish, $english)) {
            $missing[] = "{$spanish} -> {$english}";
        }

        if (! $linksTo($english, $spanish) && ! ($english === 'docs/en/README.md' && $spanish === 'README.md')) {
            $missing[] = "{$english} -> {$spanish}";
        }
    }

    expect($missing)->toBe([]);
});

test('both languages of a page have the same headings', function (string $spanish, string $english) {
    $levels = fn (string $page) => array_column(
        array_filter(Markdown::headings(Markdown::root().'/'.$page), fn (array $heading) => $heading['level'] <= 3),
        'level',
    );

    expect($levels($english))->toBe($levels($spanish));
})->with($pagesWithOnePair);

test('the English README holds the headings of both Spanish READMEs', function () {
    $count = fn (string $page) => count(Markdown::headings(Markdown::root().'/'.$page));

    expect($count('docs/en/README.md'))->toBe($count('README.md') + $count('docs/README.md'));
});

test('both languages of a page have the same images, code, diagrams and tables', function (string $spanish, string $english) {
    expect(Markdown::structure(Markdown::root().'/'.$english))->toBe(Markdown::structure(Markdown::root().'/'.$spanish));
})->with($pagesWithOnePair);

test('both languages of a page link the same glossary terms', function (string $spanish, string $english) {
    // Only the terms: a heading of the glossary has a slug in each language.
    $termIds = Markdown::explicitAnchors(Markdown::root().'/docs/glosario.md');

    $terms = function (string $page) use ($termIds): array {
        $ids = [];

        foreach (Markdown::links(Markdown::root().'/'.$page) as $link) {
            if (in_array($link['anchor'], $termIds, true) && in_array(basename($link['target']), ['glosario.md', 'glossary.md'], true)) {
                $ids[] = $link['anchor'];
            }
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    };

    expect($terms($english))->toBe($terms($spanish));
})->with($pagesWithOnePair);

test('both glossaries define the same terms', function () {
    $ids = function (string $page): array {
        $ids = Markdown::explicitAnchors(Markdown::root().'/'.$page);
        sort($ids);

        return $ids;
    };

    expect($ids('docs/en/glossary.md'))->toBe($ids('docs/glosario.md'));
});
