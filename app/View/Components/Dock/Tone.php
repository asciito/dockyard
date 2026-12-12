<?php

namespace App\View\Components\Dock;

use LogicException;

/**
 * The tones of the design system (docs/diseno/fundamentos.md): the one place
 * that decides which colour tokens a tone takes. Badges, callouts, text,
 * checks, toasts, menu bar notices and the state map read them here.
 *
 * The class strings are whole so that Tailwind finds them in this file.
 */
enum Tone: string
{
    case Neutral = 'neutral';
    case Accent = 'accent';
    case Success = 'success';
    case Warning = 'warning';
    case Danger = 'danger';
    case Info = 'info';

    /**
     * A soft surface with text in the tone: badges, callouts, notices.
     */
    public function softClasses(): string
    {
        return match ($this) {
            self::Neutral => 'bg-surface-sunken text-muted',
            self::Accent => 'bg-accent-soft text-accent-ink',
            self::Success => 'bg-success-soft text-success-ink',
            self::Warning => 'bg-warning-soft text-warning-ink',
            self::Danger => 'bg-danger-soft text-danger-ink',
            self::Info => 'bg-info-soft text-info-ink',
        };
    }

    /**
     * Text in the tone on a plain surface.
     */
    public function inkClass(): string
    {
        return match ($this) {
            self::Neutral => 'text-muted',
            self::Accent => 'text-accent-ink',
            self::Success => 'text-success-ink',
            self::Warning => 'text-warning-ink',
            self::Danger => 'text-danger-ink',
            self::Info => 'text-info-ink',
        };
    }

    /**
     * The background of a mark in the tone: a dot.
     */
    public function markClass(): string
    {
        return match ($this) {
            self::Neutral => 'bg-neutral',
            self::Accent => 'bg-accent',
            self::Success => 'bg-success',
            self::Warning => 'bg-warning',
            self::Danger => 'bg-danger',
            self::Info => 'bg-info',
        };
    }

    /**
     * The colour of an icon in the tone.
     */
    public function iconClass(): string
    {
        return match ($this) {
            self::Neutral => 'text-neutral',
            self::Accent => 'text-accent',
            self::Success => 'text-success',
            self::Warning => 'text-warning',
            self::Danger => 'text-danger',
            self::Info => 'text-info',
        };
    }

    /**
     * The icon that says the tone without its colour. Only the tones a
     * notice can take have one.
     */
    public function iconName(): string
    {
        return match ($this) {
            self::Success => 'check-circle',
            self::Warning => 'exclamation-triangle',
            self::Danger => 'x-circle',
            self::Info => 'information-circle',
            self::Neutral, self::Accent => throw new LogicException("The {$this->value} tone has no icon."),
        };
    }
}
