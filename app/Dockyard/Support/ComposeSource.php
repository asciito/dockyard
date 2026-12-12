<?php

namespace App\Dockyard\Support;

/**
 * Who wrote a project's compose file. Dockyard never edits the project's
 * own; one it generated lives in the Dockyard home.
 */
enum ComposeSource: string
{
    case Project = 'project';
    case Generated = 'generated';
}
