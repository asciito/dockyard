<?php

/*
 * Laravel Boost, only while developing. Only what differs from Boost's own
 * configuration is here: the rest comes from the package.
 *
 * AGENTS.md holds the repository's rules and nothing else. Boost writes the
 * guidelines of Claude Code to CLAUDE.md, which is not versioned and imports
 * AGENTS.md (.ai/guidelines/dockyard.md). boost.json and .mcp.json are
 * versioned.
 */

return [
    'agents' => [
        'claude_code' => [
            'guidelines_path' => 'CLAUDE.md',
        ],
    ],
];
