<?php

namespace App\Dockyard\Environment;

/**
 * What an environment check found.
 */
enum CheckStatus: string
{
    case Passed = 'passed';

    /** Something is wrong, but Dockyard works without it: it can be fixed later, from Settings. */
    case Warning = 'warning';

    /** Dockyard cannot work until it is fixed. */
    case Failed = 'failed';

    /** The check does not apply to the mode asked about (the other one's Docker, say). */
    case NotApplicable = 'not-applicable';
}
