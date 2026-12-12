<?php

namespace App\Dockyard\Exceptions;

use App\Dockyard\Support\Message;
use Illuminate\Contracts\Process\ProcessResult;
use RuntimeException;
use Throwable;

/**
 * A problem the user can understand and act on: a command that failed, a
 * compose file Dockyard cannot route, Docker not answering. Its message is
 * written once, as a template and its parameters ($reason): the CLI and the
 * logs show it in English (getMessage()), the interface in its own language
 * (localized()).
 */
class DockyardException extends RuntimeException
{
    public readonly Message $reason;

    /**
     * @param  string|Message  $message  the English template, with :placeholders for $parameters
     * @param  array<string, string|int|Message|list<Message>>  $parameters
     */
    public function __construct(string|Message $message, array $parameters = [], ?Throwable $previous = null)
    {
        $this->reason = $message instanceof Message ? $message : new Message($message, $parameters);

        parent::__construct($this->reason->english(), previous: $previous);
    }

    /**
     * The message in the language of the interface.
     */
    public function localized(): string
    {
        return $this->reason->localized();
    }

    /**
     * $what failed; the command's output, when there is any, follows on the
     * next lines, untranslated. Given a process result, the output is its
     * error output, or its standard output when the error output is empty.
     *
     * @param  array<string, string|int|Message>  $parameters  of $what
     */
    public static function commandFailed(string|Message $what, string|ProcessResult $output, array $parameters = []): self
    {
        $what = $what instanceof Message ? $what : new Message($what, $parameters);
        $output = $output instanceof ProcessResult ? ($output->errorOutput() ?: $output->output()) : $output;

        return new self(new Message($what->template, $what->parameters, trim($output)));
    }

    /**
     * A command that did not finish in time, which usually means $program,
     * the one that runs it, is not responding.
     */
    public static function timedOut(string $command, int $seconds, string $program = 'Docker'): self
    {
        return new self(new Message('`:command` did not finish within :seconds seconds. Is :program responding?', ['command' => $command, 'seconds' => $seconds, 'program' => $program]));
    }

    /**
     * The folder $path, given for a project, does not exist.
     */
    public static function missingFolder(string $path): self
    {
        return new self(new Message('The folder [:path] does not exist.', ['path' => $path]));
    }

    /**
     * A folder without a compose file that is not a Laravel, WordPress or
     * Vite project: Dockyard has no draft for it.
     */
    public static function noComposeDraft(): self
    {
        return new self(new Message('This folder has no compose file, and Dockyard only generates one for Laravel, WordPress and Vite projects. Add a compose file to it.'));
    }
}
