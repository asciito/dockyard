<?php

namespace App\Dockyard\Environment;

/**
 * What Dockyard can do about a check that did not pass. A check without
 * one is fixed by the user, as its explanation says.
 */
enum CheckFix: string
{
    case InstallHomebrew = 'install-homebrew';

    /** Install the formulae the check lists (Check::$formulae). */
    case InstallFormulae = 'install-formulae';

    /** Update the formulae the check lists, older than Dockyard needs. */
    case UpgradeFormulae = 'upgrade-formulae';

    case CreateMachine = 'create-machine';

    case StartMachine = 'start-machine';

    /** Leave the user's Docker for the Dockyard machine. */
    case UseDockyardMachine = 'use-dockyard-machine';

    /** Have the router listen on other ports. */
    case ChangeRouterPorts = 'change-router-ports';

    case CreateCa = 'create-ca';

    case TrustCa = 'trust-ca';

    case InstallCli = 'install-cli';

    /** Replace the installed command with this app's: it points elsewhere or is from another version. */
    case ReinstallCli = 'reinstall-cli';
}
