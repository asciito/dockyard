<?php

namespace App\Http\Controllers;

use App\Dockyard\Dockyard;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves a project thumbnail from ~/.dockyard/router/thumbnails. Views add
 * the file's modification time to the URL, so the image can be cached.
 */
class ThumbnailController
{
    public function __invoke(Dockyard $dockyard, string $slug): BinaryFileResponse
    {
        $project = $dockyard->project($slug);
        $thumbnail = $project ? $dockyard->thumbnail($project) : null;

        abort_if($thumbnail === null, 404);

        return response()->file($thumbnail['path'], [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
