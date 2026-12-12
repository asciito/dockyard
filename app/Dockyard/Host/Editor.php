<?php

namespace App\Dockyard\Host;

/**
 * Editors Dockyard can open a project in. The setting stores the value, the
 * command each editor installs on the PATH; the application name is the macOS
 * fallback when that command is missing. A closed list keeps the setting from
 * running an arbitrary program. The order is the one detection follows.
 */
enum Editor: string implements DesktopApplication
{
    case VisualStudioCode = 'code';
    case Cursor = 'cursor';
    case Windsurf = 'windsurf';
    case Zed = 'zed';
    case SublimeText = 'subl';
    case PhpStorm = 'phpstorm';

    public const DEFAULT = self::VisualStudioCode;

    public function application(): string
    {
        return match ($this) {
            self::VisualStudioCode => 'Visual Studio Code',
            self::Cursor => 'Cursor',
            self::Windsurf => 'Windsurf',
            self::Zed => 'Zed',
            self::SublimeText => 'Sublime Text',
            self::PhpStorm => 'PhpStorm',
        };
    }

    public function label(): string
    {
        return $this->application();
    }
}
