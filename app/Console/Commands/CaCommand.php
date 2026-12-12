<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ConfirmsDestructiveActions;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationKey;

/**
 * The local certificate authority: `create` makes it and asks macOS to trust
 * it (unless --no-trust), `trust` and `untrust` change only the trust,
 * `rotate` replaces it with a new one and `remove` deletes it. The last two
 * delete every certificate it signed, so they ask first. Every action holds
 * the certificate authority, so the app does not work on it at the same time;
 * the two that ask take it after the answer.
 */
class CaCommand extends DockyardCommand
{
    use ConfirmsDestructiveActions;

    protected $signature = 'dockyard:ca
        {action=create : create, trust, untrust, rotate or remove}
        {--no-trust : With create, do not ask macOS to trust the CA}
        {--force : With rotate or remove, do not ask first}';

    protected array $sharedParameters = ['operation'];

    protected $description = 'Create the local certificate authority and ask macOS to trust it';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'create' => ['Certificate authority ready', function () use ($dockyard) {
                $this->holdCertificateAuthority();
                $this->streaming('Creating the certificate authority', fn (callable $output) => $dockyard->createCa($output));
                $this->components->twoColumnDetail('Root CA', $dockyard->caPath());
                $this->components->twoColumnDetail('SHA-1', (string) $dockyard->caFingerprint());

                if (! $this->option('no-trust')) {
                    $this->streaming('Trusting the certificate authority', fn (callable $output) => $dockyard->trustCa($output));
                    $this->components->info('macOS trusts the CA. Firefox too, if it is installed.');
                }

                return 'Certificate authority ready';
            }],
            'trust' => ['Certificate authority trusted', function () use ($dockyard) {
                $this->holdCertificateAuthority();
                $this->streaming('Trusting the certificate authority', fn (callable $output) => $dockyard->trustCa($output));
                $this->components->info('macOS trusts the CA. Firefox too, if it is installed. Restart the browser if it had the sites open.');

                return 'macOS trusts the certificate authority';
            }],
            'untrust' => ['Certificate authority untrusted', function () use ($dockyard) {
                $this->holdCertificateAuthority();
                $dockyard->untrustCa();
                $this->components->info('The CA is no longer in the login keychain or in Firefox.');

                return 'macOS no longer trusts the certificate authority';
            }],
            'rotate' => ['Certificate authority renewed', function () use ($dockyard) {
                if (! $this->confirmDestructive('A new certificate authority replaces the current one: macOS and Firefox stop trusting it, and it is deleted with every certificate it signed.', 'Renew the certificate authority?')) {
                    return $this->nothingWas('changed');
                }

                $this->holdCertificateAuthority();
                $this->streaming('Renewing the certificate authority', fn (callable $output) => $dockyard->rotateCa($output));
                $this->components->twoColumnDetail('Root CA', $dockyard->caPath());
                $this->components->twoColumnDetail('SHA-1', (string) $dockyard->caFingerprint());
                $this->components->info('The new certificate authority signs the certificates of the projects with HTTPS.');

                return 'Certificate authority renewed';
            }],
            'remove' => ['Certificate authority removed', function () use ($dockyard) {
                if (! $this->confirmDestructive('macOS and Firefox stop trusting the certificate authority, and it is deleted with every certificate it signed. Projects with HTTPS are served over HTTP until a new one is created.', 'Delete the certificate authority?')) {
                    return $this->nothingWas('changed');
                }

                $this->holdCertificateAuthority();
                $this->streaming('Deleting the certificate authority', fn (callable $output) => $dockyard->removeCa($output));
                $this->components->info('The certificate authority is gone. Create a new one with `dockyard ca`.');

                return 'Certificate authority deleted';
            }],
        ]);
    }

    /**
     * Keep the certificate authority off the app's operations until this
     * command ends.
     *
     * @throws DockyardException when the app or another command is working on it
     */
    private function holdCertificateAuthority(): void
    {
        $this->hold(OperationKey::certificateAuthority(), 'the certificate authority');
    }
}
