<?php

namespace App\Dockyard\Operations;

use App\Dockyard\Support\Message;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

/**
 * What is known of an operation: nothing until it starts; its label, start
 * and process while it runs; and its result once it ends: it worked, failed
 * or was cancelled. A cancelled one neither worked nor failed. $notify marks
 * one launched from the app, whose result the app announces when its window
 * is not in front.
 *
 * $message says how it ended, and the interface reads it only when it failed
 * (failure()); $warnings are what the user should know about an operation
 * that still worked (warning()). Both are kept as templates, so they are read
 * in the language the interface has when it shows them. $step says what a
 * running operation is doing right now, for the operations that publish it
 * (the launch, for its layer); it goes when the operation ends. $target names
 * the one thing it works on inside its subject: a service of the project or a
 * database of the add-on.
 *
 * @phpstan-type StoredState array{running?: bool, label?: string, started_at?: string, pid?: int, notify?: bool, successful?: bool, cancelled?: bool, message?: array<string, mixed>, warnings?: list<array<string, mixed>>, finished_at?: string, step?: array<string, mixed>, target?: string}
 */
final class OperationState
{
    public function __construct(
        public readonly bool $running = false,
        public readonly ?OperationLabel $label = null,
        public readonly ?Carbon $startedAt = null,
        public readonly ?int $pid = null,
        public readonly ?bool $successful = null,
        public readonly ?Message $message = null,
        /** @var list<Message> */
        public readonly array $warnings = [],
        public readonly ?Carbon $finishedAt = null,
        public readonly bool $cancelled = false,
        public readonly bool $notify = false,
        public readonly ?Message $step = null,
        public readonly ?string $target = null,
    ) {}

    /**
     * The state of an operation that just started.
     */
    public static function started(OperationLabel $label, ?int $pid = null, bool $notify = false, ?string $target = null): self
    {
        return new self(running: true, label: $label, startedAt: now(), pid: $pid, notify: $notify, target: $target);
    }

    /**
     * Read a state written by toArray(). What it does not understand is left
     * out, so a damaged file reads as no operation at all.
     *
     * @param  array<array-key, mixed>  $stored
     */
    public static function fromArray(array $stored): self
    {
        return new self(
            running: ($stored['running'] ?? false) === true,
            label: is_string($stored['label'] ?? null) ? OperationLabel::tryFrom($stored['label']) : null,
            startedAt: self::date($stored['started_at'] ?? null),
            pid: is_int($stored['pid'] ?? null) ? $stored['pid'] : null,
            successful: is_bool($stored['successful'] ?? null) ? $stored['successful'] : null,
            message: Message::fromArray($stored['message'] ?? null),
            warnings: array_values(array_filter(array_map(Message::fromArray(...), (array) ($stored['warnings'] ?? [])))),
            finishedAt: self::date($stored['finished_at'] ?? null),
            cancelled: ($stored['cancelled'] ?? false) === true,
            notify: ($stored['notify'] ?? false) === true,
            step: Message::fromArray($stored['step'] ?? null),
            target: is_string($stored['target'] ?? null) ? $stored['target'] : null,
        );
    }

    /**
     * The state as it is stored, without the fields it does not have.
     *
     * @return StoredState
     */
    public function toArray(): array
    {
        return array_filter([
            'running' => $this->running,
            'label' => $this->label?->value,
            'started_at' => $this->startedAt?->toIso8601String(),
            'pid' => $this->pid,
            'notify' => $this->notify ?: null,
            'successful' => $this->successful,
            'cancelled' => $this->cancelled ?: null,
            'message' => $this->message?->toArray(),
            'warnings' => $this->warnings === [] ? null : array_map(fn (Message $warning) => $warning->toArray(), $this->warnings),
            'finished_at' => $this->finishedAt?->toIso8601String(),
            'step' => $this->step?->toArray(),
            'target' => $this->target,
        ], fn (mixed $value) => $value !== null);
    }

    /**
     * The same operation with its process recorded.
     */
    public function withPid(?int $pid): self
    {
        return new self($this->running, $this->label, $this->startedAt, $pid, notify: $this->notify, step: $this->step, target: $this->target);
    }

    /**
     * The same operation, now doing $step, or nothing it tells.
     */
    public function withStep(?Message $step): self
    {
        return new self($this->running, $this->label, $this->startedAt, $this->pid, notify: $this->notify, step: $step, target: $this->target);
    }

    /**
     * The same operation, ended now with this result.
     *
     * @param  list<Message>  $warnings
     */
    public function finished(bool $successful, ?Message $message = null, array $warnings = []): self
    {
        return new self(false, $this->label, $this->startedAt, $this->pid, $successful, $message, $warnings, now(), notify: $this->notify, target: $this->target);
    }

    /**
     * The same operation, cancelled now.
     */
    public function cancel(): self
    {
        return new self(false, $this->label, $this->startedAt, $this->pid, finishedAt: now(), cancelled: true, notify: $this->notify, target: $this->target);
    }

    /**
     * Whether the operation ended with an error.
     */
    public function failed(): bool
    {
        return ! $this->running && $this->successful === false;
    }

    /**
     * Why the operation failed, in the language of the interface, or null
     * unless it failed: the summary and, when Dockyard recognises the cause,
     * what to do (Message::notice()). What a command printed stays in the
     * log of the operation.
     */
    public function failure(): ?string
    {
        return $this->failed() ? (string) $this->message?->notice() : null;
    }

    /**
     * What to add to a phrase that already says the operation failed («No
     * se pudo iniciar shop»): the reason when it is Dockyard's own sentence,
     * only what to do when it came from a command, and null when there is
     * nothing more to say or it did not fail.
     */
    public function failureHint(): ?string
    {
        if (! $this->failed() || $this->message === null) {
            return null;
        }

        if ($this->message->english() === $this->message->summary()->english()) {
            return $this->message->localized();
        }

        return $this->message->cause()?->advice()->localized();
    }

    /**
     * Whether the operation worked but left something the user should know.
     */
    public function warned(): bool
    {
        return ! $this->running && $this->successful === true && $this->warnings !== [];
    }

    /**
     * What the user should know about an operation that worked, one warning
     * per line and in the language of the interface, or null unless it
     * warned.
     */
    public function warning(): ?string
    {
        if (! $this->warned()) {
            return null;
        }

        return implode("\n", array_map(fn (Message $warning) => $warning->notice(), $this->warnings));
    }

    /**
     * What the operation is doing, in the language of the interface, or
     * $fallback when it has no label («Working» unless given).
     */
    public function labelText(?string $fallback = null): string
    {
        return $this->label?->translated($this->target) ?? $fallback ?? __('Working');
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat(DATE_ATOM, $value) ?: null;
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
