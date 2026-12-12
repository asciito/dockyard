<?php

namespace App\Desktop;

use App\Dockyard\Host\Host;
use App\Dockyard\Locale;
use App\Dockyard\Settings;
use Illuminate\Support\Facades\App as Laravel;
use Illuminate\Support\Facades\Cache;
use Native\Desktop\Facades\App;
use Throwable;

/**
 * The language of the interface. The `locale` setting wins; with Auto, the
 * system's language is used when the interface is written in it, and
 * otherwise APP_LOCALE (Spanish).
 *
 * The system's language comes from NativePHP, which only answers while the
 * app runs: it is asked once at launch and kept in the cache, which every
 * process of the app shares. Without it (a browser while developing, a
 * command), the environment's LANG is used.
 */
class Localization
{
    private const SYSTEM_LOCALE_KEY = 'dockyard.system-locale';

    public function __construct(
        private readonly Settings $settings,
        private readonly Host $host,
    ) {}

    /**
     * Ask the system for its language and keep it for every later request.
     * Called at launch; a failure keeps the language remembered at an earlier
     * launch, and the environment's LANG only applies when there is none.
     */
    public function rememberSystemLocale(): void
    {
        try {
            $locale = App::getSystemLocale();
        } catch (Throwable) {
            return;
        }

        if ($locale !== '') {
            Cache::forever(self::SYSTEM_LOCALE_KEY, $locale);
        }
    }

    /**
     * The language the interface is shown in: `es` or `en`.
     */
    public function current(): string
    {
        $chosen = $this->settings->locale();

        if ($chosen !== Locale::Auto) {
            return $chosen->value;
        }

        $systemLocale = Cache::get(self::SYSTEM_LOCALE_KEY) ?? $this->host->locale();

        return Locale::fromSystem($systemLocale)->value ?? config('app.locale');
    }

    /**
     * Show translations, dates and validation messages in current() from now
     * on, in this request or in this process.
     */
    public function apply(): void
    {
        Laravel::setLocale($this->current());
    }
}
