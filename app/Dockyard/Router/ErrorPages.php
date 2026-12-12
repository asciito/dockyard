<?php

namespace App\Dockyard\Router;

use App\Dockyard\Locale;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\Slug;
use Closure;

/**
 * The router's error pages: the templates of resources/router/errors, ready
 * for Caddy to render on its own, in the interface's language.
 */
class ErrorPages
{
    /**
     * @param  Closure(): string  $locale  the interface's language (`es` or `en`), asked each time it is needed
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly Closure $locale,
    ) {}

    /**
     * The language the error pages are written in: the interface's.
     */
    public function locale(): Locale
    {
        return Locale::from(($this->locale)());
    }

    /**
     * Every error page, in the language of the interface now.
     *
     * @return array<string, string> path => contents
     */
    public function files(): array
    {
        $files = [];

        foreach (glob(resource_path('router/errors/*.html')) ?: [] as $template) {
            $files[$this->paths->errorPage(basename($template))] = $this->render($template);
        }

        return $files;
    }

    /**
     * An error page template with the reserved names written in, so the
     * "not registered" page can tell a reserved name apart without asking
     * Dockyard (Caddy renders it on its own), and its texts in the language
     * of the interface: each [[English text]] is a key of `lang/`. The
     * placeholders of a text become the Caddy template expressions that
     * print them.
     */
    private function render(string $template): string
    {
        $locale = $this->locale()->value;
        $names = array_map(fn (string $name) => json_encode($name, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), Slug::reservedNames());
        $expressions = [
            'host' => '{{$host}}',
            'status' => '{{$status}}',
            'project' => '{{$project}}',
            'upstream' => '{{$upstream}}',
            'slug' => '{{$slug}}',
            'names' => '{{range $i, $name := $reservedNames}}{{if $i}}, {{end}}<code>{{html $name}}</code>{{end}}',
            'prefix' => '{{html $reservedPrefix}}',
        ];

        $page = preg_replace_callback(
            '/\[\[(.+?)\]\]/s',
            fn (array $text) => __($text[1], $expressions, $locale),
            (string) file_get_contents($template),
        );

        return strtr((string) $page, [
            '__LOCALE__' => $locale,
            '__RESERVED_NAMES__' => implode(' ', $names),
            '__RESERVED_PREFIX__' => Slug::reservedPrefix(),
        ]);
    }
}
