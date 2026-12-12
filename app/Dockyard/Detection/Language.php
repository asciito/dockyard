<?php

namespace App\Dockyard\Detection;

/**
 * The languages ProjectDetector tells apart; `unknown` when it recognizes
 * none. The value is the key kept in DetectedStack::$language.
 */
enum Language: string
{
    case Php = 'php';
    case JavaScript = 'javascript';
    case TypeScript = 'typescript';
    case Unknown = 'unknown';

    /**
     * The grey of something with no brand: zinc 500, the grey of the palette.
     */
    public const NeutralColor = '#71717a';

    public function label(): string
    {
        return match ($this) {
            self::Php => 'PHP',
            self::JavaScript => 'JavaScript',
            self::TypeScript => 'TypeScript',
            self::Unknown => 'Unknown',
        };
    }

    /**
     * Hex color of the badge of a stack with no framework.
     */
    public function color(): string
    {
        return match ($this) {
            self::Php => '#777bb4',
            self::JavaScript => '#d4b106',
            self::TypeScript => '#3178c6',
            self::Unknown => self::NeutralColor,
        };
    }
}
