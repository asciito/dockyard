<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Support\Message;

/**
 * The result of one environment check: what it found, explained for the
 * user, and what Dockyard can do about it. Only a failed check blocks:
 * a warning can be left for later.
 */
final readonly class Check
{
    /**
     * @param  list<string>  $formulae  the Homebrew formulae that fix it, with CheckFix::InstallFormulae
     */
    public function __construct(
        public CheckId $id,
        public CheckStatus $status,
        public Message $explanation,
        public ?CheckFix $fix = null,
        public array $formulae = [],
    ) {}

    public static function passed(CheckId $id, Message $explanation): self
    {
        return new self($id, CheckStatus::Passed, $explanation);
    }

    public static function warning(CheckId $id, Message $explanation, ?CheckFix $fix = null): self
    {
        return new self($id, CheckStatus::Warning, $explanation, $fix);
    }

    /**
     * @param  list<string>  $formulae
     */
    public static function failed(CheckId $id, Message $explanation, ?CheckFix $fix = null, array $formulae = []): self
    {
        return new self($id, CheckStatus::Failed, $explanation, $fix, $formulae);
    }

    public static function notApplicable(CheckId $id, Message $explanation): self
    {
        return new self($id, CheckStatus::NotApplicable, $explanation);
    }

    public function blocks(): bool
    {
        return $this->status === CheckStatus::Failed;
    }
}
