<?php

namespace App\Dockyard\Support;

use App\Dockyard\Exceptions\DockyardException;
use RuntimeException;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The definitions of the containers Dockyard uses, written as stubs with
 * `{{ placeholder }}` marks: the compose drafts, the add-ons, the router and
 * the snapshot image. They ship in the app's stubs/ folder and are published
 * to ~/.dockyard/stubs with the same layout, where the user may edit them.
 * The published one is used when there is one, the shipped one otherwise.
 *
 * A manifest keeps the hash of each stub as Dockyard published it: a file
 * that still has it is replaced when a new version ships another one, and
 * any other was edited by the user and is never touched.
 */
final class Stubs
{
    private const PLACEHOLDER = '/\{\{\s*([a-z_]+)\s*\}\}/';

    /**
     * How long a process waits for another one that is publishing. After it,
     * it goes on with the stubs as they are: each one is whole at any time.
     */
    private const WAIT_MILLISECONDS = 5_000;

    /**
     * @param  string  $shipped  the stubs folder of the app
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly string $shipped,
    ) {}

    /**
     * Publish the stubs that are missing and update the ones the user did
     * not edit. The app calls it when it opens and each `dockyard:*` command
     * before it runs. With nothing to do it only reads the stubs, a few
     * small files, and takes no lock.
     *
     * @throws RuntimeException when a file cannot be written
     */
    public function publish(): void
    {
        if ($this->outdated() === []) {
            return;
        }

        $lock = FileLock::acquire($this->paths->stubsLock(), self::WAIT_MILLISECONDS, inherited: false);

        if ($lock === null) {
            return;
        }

        try {
            $published = $this->manifest();

            // Asked again: another process may have published while this one waited.
            foreach ($this->outdated() as $name => $contents) {
                PrivateFile::replace($this->paths->stub($name), $contents);
                $published[$name] = self::hash($contents);
            }

            JsonFile::write($this->paths->stubsManifest(), $published);
        } finally {
            $lock->release();
        }
    }

    /**
     * The published stubs the user edited, so they differ from the ones this
     * version ships. One that cannot be read counts as edited.
     *
     * @return list<string> their paths
     */
    public function edited(): array
    {
        $published = $this->manifest();
        $edited = [];

        foreach ($this->shipped() as $name => $contents) {
            $path = $this->paths->stub($name);

            if (file_exists($path) && ! $this->isUntouched($path, $contents, $published[$name] ?? null)) {
                $edited[] = $path;
            }
        }

        return $edited;
    }

    /**
     * The stub $name with its placeholders replaced, each by its text in
     * $values, which has to be safe where the stub puts it. They are
     * replaced in one pass: a value that looks like a placeholder stays.
     *
     * @param  array<string, string>  $values  text by placeholder
     * @param  list<string>  $required  the placeholders the stub cannot leave out
     *
     * @throws DockyardException when the stub cannot be read, lacks a required placeholder or has an unknown one
     */
    public function render(string $name, array $values, array $required = []): string
    {
        $contents = $this->read($name);
        preg_match_all(self::PLACEHOLDER, $contents, $matches);

        $missing = array_diff($required, $matches[1]);

        if ($missing !== []) {
            throw $this->unusable($name, new Message('it lacks :placeholders', ['placeholders' => self::placeholders($missing)]));
        }

        $unknown = array_diff($matches[1], array_keys($values));

        if ($unknown !== []) {
            throw $this->unusable($name, new Message('Dockyard has no value for :placeholders', ['placeholders' => self::placeholders($unknown)]));
        }

        return (string) preg_replace_callback(self::PLACEHOLDER, fn (array $match) => $values[$match[1]], $contents);
    }

    /**
     * render() for a stub that is a compose file, which has to be one once
     * its placeholders are replaced.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $required
     *
     * @throws DockyardException also when it is not a compose file
     */
    public function renderCompose(string $name, array $values, array $required = []): string
    {
        $contents = $this->render($name, $values, $required);

        try {
            $compose = Yaml::parse($contents, Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException) {
            throw $this->unusable($name, $this->yamlProblem($name));
        }

        if (! is_array($compose) || ! is_array($compose['services'] ?? null)) {
            throw $this->unusable($name, new Message('it has no services'));
        }

        return $contents;
    }

    /**
     * What is wrong with the YAML of the stub, with its own line numbers.
     * It is parsed again with a plain word for each placeholder: the parser
     * quotes the line that fails, and the real one may hold a password.
     */
    private function yamlProblem(string $name): Message
    {
        try {
            Yaml::parse((string) preg_replace(self::PLACEHOLDER, 'value', $this->read($name)), Yaml::PARSE_CUSTOM_TAGS);
        } catch (ParseException $e) {
            return new Message('it is not valid YAML (:reason)', ['reason' => rtrim($e->getMessage(), '.')]);
        }

        return new Message('it is not valid YAML once its placeholders are replaced');
    }

    private function read(string $name): string
    {
        try {
            $published = OptionalFile::read($this->paths->stub($name));
        } catch (RuntimeException) {
            throw $this->unusable($name, new Message('it cannot be read'));
        }

        return $published ?? (string) file_get_contents("{$this->shipped}/{$name}");
    }

    private function unusable(string $name, Message $problem): DockyardException
    {
        return new DockyardException('The stub [:path] cannot be used: :problem. Fix it, or delete it to go back to the original.', ['path' => $this->paths->stub($name), 'problem' => $problem]);
    }

    /**
     * The shipped stubs to publish: the missing ones and the ones that
     * changed since they were published and the user did not edit.
     *
     * @return array<string, string> contents by name
     */
    private function outdated(): array
    {
        $published = $this->manifest();

        return array_filter($this->shipped(), function (string $contents, string $name) use ($published): bool {
            $path = $this->paths->stub($name);

            if (! file_exists($path)) {
                return true;
            }

            $hash = $published[$name] ?? null;

            return $hash !== self::hash($contents) && $this->isUntouched($path, $contents, $hash);
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Whether the file at $path is one Dockyard wrote: the one it published
     * last ($publishedHash) or the one this version ships.
     */
    private function isUntouched(string $path, string $shipped, ?string $publishedHash): bool
    {
        $hash = @hash_file('sha256', $path);

        return $hash !== false && in_array($hash, [$publishedHash, self::hash($shipped)], true);
    }

    /**
     * @return array<string, string> contents by name, the path inside stubs/
     */
    private function shipped(): array
    {
        $stubs = [];

        foreach (Finder::create()->files()->in($this->shipped)->name('*.stub')->sortByName() as $file) {
            $stubs[$file->getRelativePathname()] = $file->getContents();
        }

        return $stubs;
    }

    /**
     * @return array<string, string> hash of each published stub, by name
     */
    private function manifest(): array
    {
        return array_filter(JsonFile::read($this->paths->stubsManifest()), is_string(...));
    }

    private static function hash(string $contents): string
    {
        return hash('sha256', $contents);
    }

    /**
     * @param  array<string>  $names
     */
    private static function placeholders(array $names): string
    {
        return implode(', ', array_map(fn (string $name) => "{{ {$name} }}", array_unique($names)));
    }
}
