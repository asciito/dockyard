<?php

namespace App\Dockyard\Detection;

/**
 * The language and framework ProjectDetector found in a folder, with what
 * the UI shows for them (labels, a color) and the port the framework's
 * server usually listens on.
 */
final class DetectedStack
{
    /**
     * @param  string  $language  a Language value, such as `php`
     * @param  string|null  $framework  a Framework value, such as `laravel`, or null when none was found
     * @param  string|null  $version  the framework's version, from the lock file or else the manifest's constraint
     * @param  string|null  $runtimeVersion  the language version the project asks for (`.nvmrc`, `require.php`…)
     * @param  string|null  $nodeVersion  the Node version the project asks for (`.nvmrc`, `.node-version`, `engines.node`), whatever its language
     * @param  int|null  $defaultPort  the port the framework's server usually listens on
     * @param  string  $color  hex color of the stack's badge
     * @param  list<string>  $evidence  files that led to the detection
     */
    public function __construct(
        public readonly string $language,
        public readonly string $languageLabel,
        public readonly ?string $framework = null,
        public readonly ?string $frameworkLabel = null,
        public readonly ?string $version = null,
        public readonly ?string $runtimeVersion = null,
        public readonly ?int $defaultPort = null,
        public readonly string $color = Language::NeutralColor,
        public readonly array $evidence = [],
        public readonly ?string $nodeVersion = null,
    ) {}

    /**
     * The framework, or null when none was found or the key kept is not
     * one ProjectDetector knows.
     */
    public function knownFramework(): ?Framework
    {
        return $this->framework === null ? null : Framework::tryFrom($this->framework);
    }

    /**
     * The framework's name, or the language's when there is no framework.
     */
    public function label(): string
    {
        return $this->frameworkLabel ?? $this->languageLabel;
    }

    /**
     * Two letters for the stack's badge: the first letter of the first two
     * words of label(), or its first two letters when it is one word.
     */
    public function initials(): string
    {
        $words = preg_split('/[\s.]+/', $this->label(), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];

        return strtoupper(count($words) > 1 ? $words[0][0].$words[1][0] : substr($words[0], 0, 2));
    }

    /**
     * The stack toArray() gave, as it is kept in the database. Null when the
     * array lacks the language, so the caller detects the stack again.
     *
     * @param  array<string, mixed>  $stack
     */
    public static function fromArray(array $stack): ?self
    {
        if (! is_string($stack['language'] ?? null) || ! is_string($stack['language_label'] ?? null)) {
            return null;
        }

        $port = $stack['default_port'] ?? null;
        $evidence = $stack['evidence'] ?? [];

        return new self(
            language: $stack['language'],
            languageLabel: $stack['language_label'],
            framework: self::stringOrNull($stack['framework'] ?? null),
            frameworkLabel: self::stringOrNull($stack['framework_label'] ?? null),
            version: self::stringOrNull($stack['version'] ?? null),
            runtimeVersion: self::stringOrNull($stack['runtime_version'] ?? null),
            defaultPort: is_int($port) ? $port : null,
            color: self::stringOrNull($stack['color'] ?? null) ?? Language::Unknown->color(),
            evidence: is_array($evidence) ? array_values(array_filter($evidence, is_string(...))) : [],
            nodeVersion: self::stringOrNull($stack['node_version'] ?? null),
        );
    }

    /**
     * @return array{language: string, language_label: string, framework: ?string, framework_label: ?string, version: ?string, runtime_version: ?string, node_version: ?string, default_port: ?int, color: string, evidence: list<string>}
     */
    public function toArray(): array
    {
        return [
            'language' => $this->language,
            'language_label' => $this->languageLabel,
            'framework' => $this->framework,
            'framework_label' => $this->frameworkLabel,
            'version' => $this->version,
            'runtime_version' => $this->runtimeVersion,
            'node_version' => $this->nodeVersion,
            'default_port' => $this->defaultPort,
            'color' => $this->color,
            'evidence' => $this->evidence,
        ];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
