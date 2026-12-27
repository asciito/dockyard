<?php

namespace Tests\Concerns;

use App\Dockyard\Dockyard;
use App\Models\Project;

/**
 * Projects registered through Dockyard::link().
 */
trait LinksProjects
{
    /**
     * Register a project folder named $name, with a routable compose whose
     * web service answers to the alias $name, plus any extra $files.
     *
     * @param  array<string, string>  $files
     */
    protected function linked(string $name = 'shop', ?string $compose = null, array $files = [], ?bool $https = null): Project
    {
        $folder = $this->projectFolder($name, ['compose.yaml' => $compose ?? $this->routableCompose(alias: $name), ...$files]);

        return app(Dockyard::class)->link($folder, https: $https);
    }

    /**
     * Register a Vite folder named $name with a compose file Dockyard
     * generates for it, without HTTPS.
     */
    protected function linkedWithGeneratedCompose(string $name, array $files = []): Project
    {
        $dockyard = app(Dockyard::class);
        $folder = $this->projectFolder($name, ['package.json' => '{"devDependencies":{"vite":"^6"}}', ...$files]);

        return $dockyard->link($folder, compose: $dockyard->draftCompose($folder, $name), https: false);
    }
}
