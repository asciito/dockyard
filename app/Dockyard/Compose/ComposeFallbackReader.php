<?php

namespace App\Dockyard\Compose;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\Message;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Tag\TaggedValue;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses compose files on Dockyard's own, for when Compose does not resolve
 * the model (ComposeResolver): the files merged in order as Compose merges
 * them, maps key by key, lists one after the other, any other value
 * replaced. Variables, includes and profiles are not applied.
 */
final class ComposeFallbackReader
{
    /**
     * $files parsed and merged in order, on top of $base when given (a
     * compose file already read, such as one not written yet).
     *
     * @param  non-empty-list<string>  $files
     * @param  array<array-key, mixed>  $base
     * @return array<array-key, mixed>
     *
     * @throws DockyardException when one is not a YAML mapping; with more than one file, or with $base, the message names it
     */
    public function read(array $files, array $base = []): array
    {
        $merged = $base;

        foreach ($files as $file) {
            try {
                $merged = self::merge($merged, $this->parse((string) file_get_contents($file)));
            } catch (DockyardException $e) {
                throw count($files) > 1 || $base !== [] ? new DockyardException(new Message('In :file: :reason', ['file' => basename($file), 'reason' => $e->reason])) : $e;
            }
        }

        return $merged;
    }

    /**
     * $yaml parsed as one compose file.
     *
     * @return array<array-key, mixed>
     *
     * @throws DockyardException when it is not a YAML mapping
     */
    public function readContents(string $yaml): array
    {
        return self::merge([], $this->parse($yaml));
    }

    /**
     * Like readContents(), but YAML without services under `services:` is
     * refused too.
     *
     * @return array<array-key, mixed>
     *
     * @throws DockyardException
     */
    public function readValidContents(string $yaml): array
    {
        return self::merge([], $this->parseValid($yaml));
    }

    /**
     * $override merged on top of $base, as Compose merges its files. A value
     * tagged `!reset` removes the key and one tagged `!override` replaces it
     * instead of being merged; no tag is left in the result.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    private static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            if ($value instanceof TaggedValue && in_array($value->getTag(), ['reset', 'override'], true)) {
                unset($base[$key]);

                if ($value->getTag() === 'reset') {
                    continue;
                }

                $value = $value->getValue();
            }

            $current = $base[$key] ?? null;

            if (! is_array($value)) {
                $base[$key] = $value;

                continue;
            }

            $base[$key] = is_array($current) && array_is_list($value) && array_is_list($current)
                ? array_values(array_unique([...$current, ...self::merge([], $value)], SORT_REGULAR))
                : self::merge(is_array($current) ? $current : [], $value);
        }

        return $base;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function parse(string $yaml): array
    {
        $compose = self::decode($yaml);

        if (! is_array($compose)) {
            throw new DockyardException('The compose file is empty or not a mapping.');
        }

        return $compose;
    }

    /**
     * $yaml parsed, or a DockyardException when it is not YAML, not a
     * mapping, or has no services under `services:`.
     *
     * @return array<array-key, mixed>
     *
     * @throws DockyardException
     */
    private function parseValid(string $yaml): array
    {
        $compose = self::decode($yaml);

        if (! is_array($compose) || ! is_array($compose['services'] ?? null) || $compose['services'] === []) {
            throw new DockyardException('The compose file must define at least one service under `services:`.');
        }

        return $compose;
    }

    /**
     * @throws DockyardException when $yaml is not valid YAML
     */
    private static function decode(string $yaml): mixed
    {
        try {
            return Yaml::parse($yaml, Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException $e) {
            throw new DockyardException('The compose file is not valid YAML: :error', ['error' => $e->getMessage()]);
        }
    }
}
