<?php

namespace App\Dockyard\Operations;

/**
 * What an operation is doing, as the interface shows it while it runs. The
 * English phrase is what the state file stores and the key of its
 * translation in `lang/`.
 */
enum OperationLabel: string
{
    case Starting = 'Starting';
    case Stopping = 'Stopping';
    case Restarting = 'Restarting';
    case StartingService = 'Starting a service';
    case StoppingService = 'Stopping a service';
    case RestartingService = 'Restarting a service';
    case Removing = 'Removing';
    case ApplyingChanges = 'Applying changes';
    case ResettingData = 'Resetting the data';
    case CreatingDatabase = 'Creating a database';
    case RemovingDatabase = 'Deleting a database';
    case IssuingCertificate = 'Issuing the certificate';
    case RegeneratingCertificate = 'Regenerating the certificate';
    case TurningHttpsOff = 'Turning HTTPS off';
    case ApplyingCaddyConfiguration = 'Applying the Caddy configuration';
    case CapturingThumbnail = 'Capturing the thumbnail';
    case UpdatingThumbnails = 'Updating the thumbnails';
    case StartingRouter = 'Starting the router';
    case StoppingRouter = 'Stopping the router';
    case ApplyingRouterChanges = 'Applying changes to the router';
    case ReloadingCaddyConfiguration = 'Reloading the Caddy configuration';
    case StoppingEverything = 'Stopping everything';
    case CreatingCertificateAuthority = 'Creating the certificate authority';
    case TrustingCertificateAuthority = 'Trusting the certificate authority';
    case UntrustingCertificateAuthority = 'Removing the trust in the certificate authority';
    case RenewingCertificateAuthority = 'Renewing the certificate authority';
    case DeletingCertificateAuthority = 'Deleting the certificate authority';
    case InstallingCli = 'Installing the dockyard command';
    case Adding = 'Adding';
    case UpdatingRegistration = 'Updating the registration';
    case SavingConfiguration = 'Saving the configuration';
    case ChangingDomain = 'Changing the domain';
    case CreatingMachine = 'Creating the Dockyard machine';
    case StartingMachine = 'Starting the Dockyard machine';
    case StoppingMachine = 'Stopping the Dockyard machine';
    case RestartingMachine = 'Restarting the Dockyard machine';
    case DeletingMachine = 'Deleting the Dockyard machine';
    case RecoveringMachine = 'Starting the Dockyard machine again';
    case ChangingMachine = 'Changing the Dockyard machine';
    case ChangingRuntime = 'Changing the Docker Dockyard uses';
    case StartingDockyard = 'Starting Dockyard';
    case InstallingTools = 'Installing what Dockyard needs';
    case UpdatingTools = 'Updating Dockyard\'s tools';
    case DeletingVolumes = 'Deleting the leftover volumes';
    case Sharing = 'Sharing on the internet';
    case StoppingShare = 'Stopping the sharing';

    /**
     * The label in the language of the interface. An operation on one service
     * of a project or one database of an add-on names it when $target is
     * given («Deteniendo queue»).
     */
    public function translated(?string $target = null): string
    {
        $named = $target === null ? null : match ($this) {
            self::StartingService => 'Starting :target',
            self::StoppingService => 'Stopping :target',
            self::RestartingService => 'Restarting :target',
            self::CreatingDatabase => 'Creating the database :target',
            self::RemovingDatabase => 'Deleting the database :target',
            default => null,
        };

        return __($named ?? $this->value, ['target' => $target]);
    }

    /**
     * How the operation ended, in a phrase of the interface: «Se inició
     * shop», «No se pudo iniciar shop». $subject names what it acted on;
     * operations of the whole app have none. $target names the service or
     * the database inside it («Se detuvo queue de shop»); an operation
     * recorded without it says «un servicio», «una base de datos».
     */
    public function outcome(bool $successful, OperationKey $key, ?string $subject = null, ?string $target = null): string
    {
        [$done, $failed] = match ($this) {
            self::Starting => ['Started :subject', 'Could not start :subject'],
            self::Stopping => ['Stopped :subject', 'Could not stop :subject'],
            self::Restarting => ['Restarted :subject', 'Could not restart :subject'],
            self::StartingService => $target === null
                ? ['Started a service of :subject', 'Could not start a service of :subject']
                : ['Started :target of :subject', 'Could not start :target of :subject'],
            self::StoppingService => $target === null
                ? ['Stopped a service of :subject', 'Could not stop a service of :subject']
                : ['Stopped :target of :subject', 'Could not stop :target of :subject'],
            self::RestartingService => $target === null
                ? ['Restarted a service of :subject', 'Could not restart a service of :subject']
                : ['Restarted :target of :subject', 'Could not restart :target of :subject'],
            self::Removing => $key->type === OperationType::Addon
                ? ['Deleted :subject', 'Could not delete :subject']
                : ['Removed :subject', 'Could not remove :subject'],
            self::ApplyingChanges => ['Applied the changes to :subject', 'Could not apply the changes to :subject'],
            self::ResettingData => ['Reset the data of :subject', 'Could not reset the data of :subject'],
            self::CreatingDatabase => $target === null
                ? ['Created a database in :subject', 'Could not create a database in :subject']
                : ['Created the database :target in :subject', 'Could not create the database :target in :subject'],
            self::RemovingDatabase => $target === null
                ? ['Deleted a database of :subject', 'Could not delete a database of :subject']
                : ['Deleted the database :target of :subject', 'Could not delete the database :target of :subject'],
            self::IssuingCertificate => ['Issued the certificate of :subject', 'Could not issue the certificate of :subject'],
            self::RegeneratingCertificate => ['Regenerated the certificate of :subject', 'Could not regenerate the certificate of :subject'],
            self::TurningHttpsOff => ['Turned HTTPS off on :subject', 'Could not turn HTTPS off on :subject'],
            self::ApplyingCaddyConfiguration => ['Applied the Caddy configuration of :subject', 'Could not apply the Caddy configuration of :subject'],
            self::CapturingThumbnail => ['Captured the thumbnail of :subject', 'Could not capture the thumbnail of :subject'],
            self::UpdatingThumbnails => ['Updated the thumbnails', 'Could not update the thumbnails'],
            self::StartingRouter => ['Started the router', 'Could not start the router'],
            self::StoppingRouter => ['Stopped the router', 'Could not stop the router'],
            self::ApplyingRouterChanges => ['Applied the changes to the router', 'Could not apply the changes to the router'],
            self::ReloadingCaddyConfiguration => ['Reloaded the Caddy configuration', 'Could not reload the Caddy configuration'],
            self::StoppingEverything => ['Stopped everything', 'Could not stop everything'],
            self::CreatingCertificateAuthority => ['Created the certificate authority', 'Could not create the certificate authority'],
            self::TrustingCertificateAuthority => ['Trusted the certificate authority', 'Could not trust the certificate authority'],
            self::UntrustingCertificateAuthority => ['Removed the trust in the certificate authority', 'Could not remove the trust in the certificate authority'],
            self::RenewingCertificateAuthority => ['Renewed the certificate authority', 'Could not renew the certificate authority'],
            self::DeletingCertificateAuthority => ['Deleted the certificate authority', 'Could not delete the certificate authority'],
            self::InstallingCli => ['Installed the dockyard command', 'Could not install the dockyard command'],
            self::Adding => ['Added :subject', 'Could not add :subject'],
            self::UpdatingRegistration => ['Updated the registration of :subject', 'Could not update the registration of :subject'],
            self::SavingConfiguration => ['Saved the configuration of :subject', 'Could not save the configuration of :subject'],
            self::ChangingDomain => ['Changed the domain of :subject', 'Could not change the domain of :subject'],
            self::CreatingMachine => ['Created the Dockyard machine', 'Could not create the Dockyard machine'],
            self::StartingMachine => ['Started the Dockyard machine', 'Could not start the Dockyard machine'],
            self::StoppingMachine => ['Stopped the Dockyard machine', 'Could not stop the Dockyard machine'],
            self::RestartingMachine => ['Restarted the Dockyard machine', 'Could not restart the Dockyard machine'],
            self::DeletingMachine => ['Deleted the Dockyard machine', 'Could not delete the Dockyard machine'],
            self::RecoveringMachine => ['Started the Dockyard machine again', 'Could not start the Dockyard machine again'],
            self::ChangingMachine => ['Changed the Dockyard machine', 'Could not change the Dockyard machine'],
            self::ChangingRuntime => ['Changed the Docker Dockyard uses', 'Could not change the Docker Dockyard uses'],
            self::StartingDockyard => ['Started everything when Dockyard opened', 'Could not start everything when Dockyard opened'],
            self::InstallingTools => ['Installed what Dockyard needs', 'Could not install what Dockyard needs'],
            self::UpdatingTools => ['Updated Dockyard\'s tools', 'Could not update Dockyard\'s tools'],
            self::Sharing => ['Shared :subject on the internet', 'Could not share :subject on the internet'],
            self::StoppingShare => ['Stopped sharing :subject', 'Could not stop sharing :subject'],
            self::DeletingVolumes => ['Deleted the leftover volumes', 'Could not delete the leftover volumes'],
        };

        return __($successful ? $done : $failed, ['subject' => $subject ?? $key->subject ?? '', 'target' => $target ?? '']);
    }
}
