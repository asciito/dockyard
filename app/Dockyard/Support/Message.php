<?php

namespace App\Dockyard\Support;

use Stringable;

/**
 * Something the domain tells the user, written once: an English template
 * with :placeholders and its parameters. The CLI and the logs read it in
 * English (english()); the interface, in its own language (localized()),
 * with the template as the key of lang/es.json.
 *
 * A parameter can be another Message, rendered in the same language, or a
 * list of them, one per line and each after «- ». $detail is what a command
 * printed: it is never translated and goes after a colon on the next lines,
 * or becomes a full stop when the command printed nothing. The interface
 * tells a failure with notice(), which leaves that output to the log and
 * adds what to do when Dockyard recognises its cause (KnownCause).
 *
 * @phpstan-type Parameter string|int|Message|list<Message>
 * @phpstan-type StoredMessage array{template: string, parameters?: array<string, mixed>, detail?: string}
 */
final readonly class Message implements Stringable
{
    /**
     * @param  array<string, Parameter>  $parameters
     */
    public function __construct(
        public string $template,
        public array $parameters = [],
        public ?string $detail = null,
    ) {}

    /**
     * Text that is not Dockyard's own and so is never translated, such as
     * the message of an error Dockyard did not expect.
     */
    public static function raw(string $text): self
    {
        return new self(':text', ['text' => $text]);
    }

    public function english(): string
    {
        $replacements = [];

        foreach ($this->rendered(fn (Message $message) => $message->english()) as $name => $value) {
            $replacements[":{$name}"] = $value;
        }

        return $this->withDetail(strtr($this->template, $replacements));
    }

    public function localized(): string
    {
        return $this->withDetail(__($this->template, $this->rendered(fn (Message $message) => $message->localized())));
    }

    /**
     * The same message without what the commands printed, here and in the
     * messages among its parameters: «No se pudo iniciar shop.»
     */
    public function summary(): self
    {
        $parameters = array_map(fn (mixed $value) => match (true) {
            $value instanceof self => $value->summary(),
            is_array($value) => array_map(fn (Message $message) => $message->summary(), $value),
            default => $value,
        }, $this->parameters);

        return new self($this->template, $parameters, $this->detail === null ? null : '');
    }

    /**
     * The cause Dockyard recognises in what the commands printed, here or in
     * the messages among its parameters.
     */
    public function cause(): ?KnownCause
    {
        if ($this->detail !== null && ($cause = KnownCause::in($this->detail)) !== null) {
            return $cause;
        }

        foreach ($this->parameters as $value) {
            foreach (is_array($value) ? $value : [$value] as $message) {
                if ($message instanceof self && ($cause = $message->cause()) !== null) {
                    return $cause;
                }
            }
        }

        return null;
    }

    /**
     * How the interface tells it: the summary in its language and, when the
     * cause is known, what to do. The output stays in the log.
     */
    public function notice(): string
    {
        $summary = $this->summary()->localized();
        $cause = $this->cause();

        return $cause === null ? $summary : $summary.' '.$cause->advice()->localized();
    }

    public function __toString(): string
    {
        return $this->english();
    }

    /**
     * The message as it is stored, such as the reason of a failed operation.
     *
     * @return StoredMessage
     */
    public function toArray(): array
    {
        $parameters = array_map(fn (mixed $value) => match (true) {
            $value instanceof self => $value->toArray(),
            is_array($value) => array_map(fn (Message $message) => $message->toArray(), $value),
            default => $value,
        }, $this->parameters);

        return array_filter([
            'template' => $this->template,
            'parameters' => $parameters,
            'detail' => $this->detail,
        ], fn (mixed $value) => $value !== null && $value !== []);
    }

    /**
     * Read a message written by toArray(), or null when $stored is not one.
     */
    public static function fromArray(mixed $stored): ?self
    {
        if (! is_array($stored) || ! is_string($stored['template'] ?? null)) {
            return null;
        }

        $parameters = [];

        foreach ((array) ($stored['parameters'] ?? []) as $name => $value) {
            $parameters[(string) $name] = match (true) {
                is_string($value), is_int($value) => $value,
                is_array($value) && array_is_list($value) => array_values(array_filter(array_map(self::fromArray(...), $value))),
                default => self::fromArray($value) ?? '',
            };
        }

        return new self($stored['template'], $parameters, is_string($stored['detail'] ?? null) ? $stored['detail'] : null);
    }

    /**
     * The parameters as text, with the messages among them rendered by $render.
     *
     * @param  callable(Message): string  $render
     * @return array<string, string>
     */
    private function rendered(callable $render): array
    {
        return array_map(fn (mixed $value) => match (true) {
            $value instanceof self => $render($value),
            is_array($value) => implode("\n", array_map(fn (Message $message) => '- '.$render($message), $value)),
            default => (string) $value,
        }, $this->parameters);
    }

    private function withDetail(string $text): string
    {
        return match ($this->detail) {
            null => $text,
            '' => $text.'.',
            default => $text.":\n".$this->detail,
        };
    }
}
