<?php

namespace App\Console;

use App\Dockyard\Support\Message;

/**
 * What a command's work returns to DockyardCommand::perform() when its
 * summary is also the last line the user should read: perform() prints it
 * and records it. A plain string or Message is only recorded, because the
 * command already told its result in its own words.
 */
final readonly class Summary
{
    public function __construct(public string $text) {}

    /**
     * The summary as the message perform() prints and records.
     */
    public function message(): Message
    {
        return Message::raw($this->text);
    }
}
