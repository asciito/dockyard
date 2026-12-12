<?php

namespace App\Dockyard\Support;

use Illuminate\Support\Facades\Log;

/**
 * Reads and writes the JSON files under ~/.dockyard that the app and the
 * CLI share.
 */
final class JsonFile
{
    /**
     * The decoded file, or $default when it is missing, also when another
     * process deletes it while it is being read. A damaged file (not a JSON
     * object or array) also reads as $default, but it is first set aside as
     * `<file>.damaged` (`.damaged-2` and on when that one is taken), logged
     * and reported as a warning, so the next write does not replace what it
     * held.
     *
     * @param  array<array-key, mixed>  $default
     * @return array<array-key, mixed>
     */
    public static function read(string $path, array $default = []): array
    {
        $contents = OptionalFile::read($path);

        if ($contents === null) {
            return $default;
        }

        $data = json_decode($contents, true);

        if (is_array($data)) {
            return $data;
        }

        self::setAside($path);

        return $default;
    }

    /**
     * Atomic write so the CLI and the app never observe a half-written file,
     * readable by the user only. Data that cannot be encoded throws before
     * the file is touched.
     *
     * @param  array<array-key, mixed>  $data
     *
     * @throws \JsonException
     */
    public static function write(string $path, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        PrivateFile::replace($path, $json."\n");
    }

    /**
     * How many names, from `.damaged` to `.damaged-100`, are tried before
     * giving up on setting a damaged file aside.
     */
    private const int SET_ASIDE_ATTEMPTS = 100;

    private static function setAside(string $path): void
    {
        $damaged = self::claimDamagedName($path);

        if ($damaged === null) {
            Log::warning('Could not set aside a damaged JSON file: no free name from .damaged to .damaged-'.self::SET_ASIDE_ATTEMPTS.' could be claimed.', ['path' => $path]);

            return;
        }

        if (! @rename($path, $damaged)) {
            @unlink($damaged);
            Log::warning('Could not read or set aside a damaged JSON file.', ['path' => $path]);

            return;
        }

        $message = new Message('[:path] could not be read, so Dockyard used the defaults. It was kept as [:damaged].', ['path' => $path, 'damaged' => $damaged]);

        Log::warning($message->english());
        app(Warnings::class)->add($message);
    }

    /**
     * Creates the first free `.damaged` name with an exclusive open, so two
     * processes that set aside the same file at once never pick the same
     * name; the rename then replaces this empty placeholder.
     */
    private static function claimDamagedName(string $path): ?string
    {
        for ($attempt = 1; $attempt <= self::SET_ASIDE_ATTEMPTS; $attempt++) {
            $damaged = $attempt === 1 ? "{$path}.damaged" : "{$path}.damaged-{$attempt}";
            $handle = @fopen($damaged, 'x');

            if ($handle !== false) {
                fclose($handle);

                return $damaged;
            }
        }

        return null;
    }
}
