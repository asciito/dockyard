<?php

namespace App\Dockyard\Host;

/**
 * Terminals Dockyard can open a project folder in. The setting stores the
 * value; a closed list keeps it from running an arbitrary program. The
 * order is the one detection follows: Terminal comes with macOS, so it is
 * the last one, for when no other is installed.
 */
enum Terminal: string implements DesktopApplication
{
    case ITerm = 'iterm';
    case Ghostty = 'ghostty';
    case Warp = 'warp';
    case Terminal = 'terminal';

    public const DEFAULT = self::Terminal;

    public function application(): string
    {
        return match ($this) {
            self::ITerm => 'iTerm',
            self::Ghostty => 'Ghostty',
            self::Warp => 'Warp',
            self::Terminal => 'Terminal',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ITerm => 'iTerm2',
            default => $this->application(),
        };
    }

    /**
     * The `open` arguments that open $path in this terminal. Warp does not
     * take a folder with `open -a`: it has its own link (docs.warp.dev,
     * "Warp URI Scheme"). The others open a window or a tab there.
     *
     * @return list<string>
     */
    public function openArguments(string $path): array
    {
        return match ($this) {
            self::Warp => ['warp://action/new_window?'.http_build_query(['path' => $path], encoding_type: PHP_QUERY_RFC3986)],
            default => ['-a', $this->application(), $path],
        };
    }
}
