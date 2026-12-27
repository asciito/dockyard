<?php

namespace App\Dockyard\Sharing;

/**
 * The Vite dev server of a shared project, as its gateway reaches it.
 */
final readonly class ViteServer
{
    /**
     * @param  string  $upstream  its address on the shared network (`https://shop-vite:5173`)
     * @param  non-empty-list<string>  $authorities  every `<host>:<port>` the pages may load it from on this Mac, the one it expects first
     * @param  string  $sources  the folder of the project with the files it compiles (`resources`, `src`)
     */
    public function __construct(
        public string $upstream,
        public array $authorities,
        public string $sources,
    ) {}
}
