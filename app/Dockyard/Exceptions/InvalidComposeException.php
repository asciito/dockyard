<?php

namespace App\Dockyard\Exceptions;

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Support\Message;

/**
 * The compose file has errors that keep Dockyard from routing the project.
 * The report goes with it, so the UI can show every error.
 */
class InvalidComposeException extends DockyardException
{
    public function __construct(public readonly ComposeReport $report)
    {
        parent::__construct(new Message("The compose file can't be routed by Dockyard:\n:errors", ['errors' => $report->errors]));
    }
}
