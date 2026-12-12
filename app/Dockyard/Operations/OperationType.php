<?php

namespace App\Dockyard\Operations;

/**
 * What an operation is about. Some types act on one subject (a project, an
 * add-on), the rest on Dockyard as a whole.
 */
enum OperationType: string
{
    /** Start, stop, restart, secure or apply a project. Subject: its slug. */
    case Project = 'project';

    /** Start, stop, restart or reset an add-on. Subject: its key. */
    case Addon = 'addon';

    /** Capture the thumbnail of a project. Subject: its slug. */
    case Thumbnail = 'thumbnail';

    /** Start or stop the router. */
    case Router = 'router';

    /** Stop every project, the add-ons and the router. */
    case Teardown = 'teardown';

    /** Capture every thumbnail that is due. */
    case Thumbnails = 'thumbnails';

    /** Create the local certificate authority, trust it or stop trusting it. */
    case CertificateAuthority = 'ca';

    /** Install the `dockyard` command in the PATH. */
    case Cli = 'cli';

    /** Create, start, stop, restart or delete the Dockyard machine. */
    case Runtime = 'runtime';

    /** Start what Dockyard starts when it opens: Docker, the router and the marked add-ons and projects. */
    case Launch = 'launch';

    /** Install what this Mac lacks with Homebrew, or update what Dockyard installed. */
    case Setup = 'setup';

    /** Delete volumes left over by add-ons and projects that are gone. */
    case Volumes = 'volumes';

    /**
     * Whether an operation of this type names the project or add-on it acts on.
     */
    public function hasSubject(): bool
    {
        return match ($this) {
            self::Project, self::Addon, self::Thumbnail => true,
            self::Router, self::Teardown, self::Thumbnails, self::CertificateAuthority, self::Cli, self::Runtime, self::Launch, self::Setup, self::Volumes => false,
        };
    }
}
