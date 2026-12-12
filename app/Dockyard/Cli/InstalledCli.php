<?php

namespace App\Dockyard\Cli;

/**
 * The `dockyard` script found in the PATH, read back: the PHP and the
 * artisan it runs. Settings and `dockyard doctor` use it to say why an
 * installed script is not this app's: the app it points to was moved or
 * deleted, it is another copy of Dockyard, or another version of this one.
 */
final readonly class InstalledCli
{
    public function __construct(
        public string $php,
        public string $artisan,
    ) {}

    /**
     * The script $contents, or null when it is not one CliScript wrote.
     */
    public static function fromScript(string $contents): ?self
    {
        $php = self::value($contents, 'PHP_BIN');
        $artisan = self::value($contents, 'ARTISAN');

        if ($php === null || $artisan === null) {
            return null;
        }

        return new self($php, $artisan);
    }

    /**
     * Whether its PHP or its artisan are no longer there: the app it was
     * installed from was moved, renamed or deleted, and the script fails.
     */
    public function isGone(): bool
    {
        return ! is_file($this->php) || ! is_file($this->artisan);
    }

    /**
     * Whether it runs the artisan at $artisan, that is, the same copy of
     * Dockyard.
     */
    public function runs(string $artisan): bool
    {
        return $this->artisan === $artisan;
    }

    /**
     * The app it belongs to, as the user knows it: the .app bundle that
     * holds its artisan, or the artisan's folder outside a bundle (in
     * development).
     */
    public function app(): string
    {
        if (preg_match('#^(.+?\.app)/#', $this->artisan, $bundle) === 1) {
            return $bundle[1];
        }

        return dirname($this->artisan);
    }

    /**
     * The value of the shell variable $name, as CliScript::render() writes
     * it: on its own line, in single quotes, with each quote inside as '\''.
     */
    private static function value(string $contents, string $name): ?string
    {
        if (preg_match("/^{$name}='(.*)'$/m", $contents, $match) !== 1) {
            return null;
        }

        return str_replace("'\\''", "'", $match[1]);
    }
}
