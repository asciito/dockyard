<?php

namespace App\Dockyard\Compose;

/**
 * One entry of a service's `ports:` list, read the way Compose reads it.
 * Both syntaxes are accepted: the short one (`"8080:80"`,
 * `"127.0.0.1:8080:80/tcp"`, `"8000-8001:80"`) and the long one
 * (`{ target: 80, published: "8080" }`).
 *
 * Variables are interpolated before anything else, because a default can
 * hold a colon: `${FORWARD_DB_PORT:-3306}:3306` publishes 3306, not a range.
 * A variable that is not set and has no default is empty, as in Compose.
 */
final readonly class PortMapping
{
    private const BRACED_VARIABLE = '/\$\{([A-Za-z_][A-Za-z0-9_]*)(?:(:?[-?+])([^{}]*))?\}/';

    private const PLAIN_VARIABLE = '/\$([A-Za-z_][A-Za-z0-9_]*)/';

    /** Stands for an escaped `$$` while the variables are interpolated. */
    private const ESCAPED_DOLLAR = "\0";

    /** The highest TCP port. */
    public const LAST_PORT = 65535;

    /**
     * @param  list<int>  $published  host ports the entry publishes; empty when Compose picks one at random or it cannot be read
     * @param  list<int>  $targets  container ports the entry maps
     * @param  string|null  $hostIp  the host address it publishes on, without brackets (`127.0.0.1`, `::1`); null for every address
     */
    private function __construct(
        public array $published,
        public array $targets,
        public ?string $hostIp = null,
    ) {}

    /**
     * @param  mixed  $entry  the entry as the YAML parser returns it
     * @param  array<string, string>  $variables  what Compose interpolates with (the project's `.env`)
     */
    public static function parse(mixed $entry, array $variables = []): self
    {
        if (is_array($entry)) {
            return new self(
                self::range(self::interpolate((string) ($entry['published'] ?? ''), $variables)),
                self::range(self::interpolate((string) ($entry['target'] ?? ''), $variables)),
                self::address(self::interpolate((string) ($entry['host_ip'] ?? ''), $variables)),
            );
        }

        if (! is_scalar($entry)) {
            return new self([], []);
        }

        $withoutProtocol = explode('/', self::interpolate((string) $entry, $variables))[0];
        $parts = explode(':', $withoutProtocol);

        // A bare "80" publishes a random host port. With more parts, the
        // last two are the host and container ports: an IP address may come
        // first, and "127.0.0.1::80" leaves the host port to Compose too.
        $published = count($parts) > 1 ? $parts[count($parts) - 2] : '';
        $hostIp = implode(':', array_slice($parts, 0, -2));

        return new self(self::range($published), self::range((string) end($parts)), self::address($hostIp));
    }

    /**
     * A TCP port written in a compose file, or null when it is not a number
     * from 1 to 65535 (a typo, a variable that was left empty).
     */
    public static function port(mixed $value): ?int
    {
        $value = trim((string) $value);

        if (! ctype_digit($value) || (int) $value < 1 || (int) $value > self::LAST_PORT) {
            return null;
        }

        return (int) $value;
    }

    /**
     * A host address as Compose takes it, without the brackets of an IPv6
     * one (`[::1]`), or null when it is empty: every address.
     */
    private static function address(string $value): ?string
    {
        $address = trim(trim($value), '[]');

        return $address === '' ? null : $address;
    }

    /**
     * The ports of `"8000"` or `"8000-8001"`, or none when either end is not
     * a valid port or the range runs backwards (Compose rejects those too).
     *
     * @return list<int>
     */
    private static function range(string $value): array
    {
        [$from, $to] = array_pad(explode('-', $value, 2), 2, null);
        $from = self::port($from);
        $to = $to === null ? $from : self::port($to);

        if ($from === null || $to === null || $from > $to) {
            return [];
        }

        return range($from, $to);
    }

    /**
     * Compose's interpolation: `$VAR`, `${VAR}`, `${VAR:-default}`,
     * `${VAR-default}`, `${VAR:?error}`, `${VAR?error}`, `${VAR:+other}`,
     * `${VAR+other}`, nested defaults and `$$` for a literal dollar sign.
     * A variable that would make Compose fail (`?`) is read as empty.
     *
     * @param  array<string, string>  $variables
     */
    private static function interpolate(string $value, array $variables): string
    {
        $value = str_replace('$$', self::ESCAPED_DOLLAR, $value);

        // The pattern only matches braces with no braces inside, so each
        // pass resolves the innermost variables of a nested default.
        do {
            $value = preg_replace_callback(
                self::BRACED_VARIABLE,
                fn (array $match) => self::resolve($match[1], $match[2] ?? '', $match[3] ?? '', $variables),
                $value,
                -1,
                $replaced,
            );
        } while ($replaced > 0);

        $value = preg_replace_callback(self::PLAIN_VARIABLE, fn (array $match) => self::literal($variables[$match[1]] ?? ''), $value);

        return str_replace(self::ESCAPED_DOLLAR, '$', $value);
    }

    /**
     * @param  string  $operator  `:-`, `-`, `:?`, `?`, `:+`, `+` or empty
     * @param  array<string, string>  $variables
     */
    private static function resolve(string $name, string $operator, string $operand, array $variables): string
    {
        $value = $variables[$name] ?? null;

        // With a colon, an empty value counts as not set.
        $isSet = str_starts_with($operator, ':') ? ($value ?? '') !== '' : $value !== null;

        return match (ltrim($operator, ':')) {
            '-' => $isSet ? self::literal($value) : $operand,
            '+' => $isSet ? $operand : '',
            default => $isSet ? self::literal($value) : '',
        };
    }

    /**
     * A variable's value is not interpolated again: its dollar signs stay
     * as they are, so `VAR='${VAR}'` cannot loop.
     */
    private static function literal(?string $value): string
    {
        return str_replace('$', self::ESCAPED_DOLLAR, (string) $value);
    }
}
