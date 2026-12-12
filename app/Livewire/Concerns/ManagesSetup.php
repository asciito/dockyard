<?php

namespace App\Livewire\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Environment\Check;
use App\Dockyard\Environment\CheckStatus;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\View\PathMask;

/**
 * What the setup assistant and the environment card of Settings share to
 * set up this Mac: the rows of the environment checks, what fixes them
 * (the CA, the `dockyard` command) and installing what is missing.
 * Used with InteractsWithDesktop.
 */
trait ManagesSetup
{
    public bool $confirmingInstall = false;

    /**
     * «Instalar» in the confirmation: install what is missing in the
     * background, as the `setup` operation.
     */
    public function installMissing(Dockyard $dockyard): void
    {
        $this->confirmingInstall = false;
        $command = $this->setupCommand($dockyard);

        if ($command === null) {
            return;
        }

        if ($this->operate(OperationKey::setup(), OperationLabel::InstallingTools, $command)) {
            $this->installStarted();
        }
    }

    public function createCa(): void
    {
        $this->operate(OperationKey::certificateAuthority(), OperationLabel::CreatingCertificateAuthority, ['dockyard:ca']);
    }

    /**
     * Ask macOS to trust the CA in the background: its password dialog
     * waits for the user.
     */
    public function trustCa(Dockyard $dockyard): void
    {
        if (! $dockyard->caExists()) {
            $this->notify(__('Create the certificate authority first.'), 'danger');

            return;
        }

        $this->operate(OperationKey::certificateAuthority(), OperationLabel::TrustingCertificateAuthority, ['dockyard:ca', '--', 'trust']);
    }

    /**
     * Install the command in the background: the administrator dialog
     * waits for the user.
     */
    public function installCli(): void
    {
        $this->operate(OperationKey::cli(), OperationLabel::InstallingCli, ['dockyard:install-cli']);
    }

    /**
     * The `dockyard:setup` command that installs what is missing, or null
     * when it must not run.
     *
     * @return non-empty-list<string>|null
     */
    abstract protected function setupCommand(Dockyard $dockyard): ?array;

    /**
     * The installation was launched.
     */
    protected function installStarted(): void {}

    /**
     * The rows of the environment checks that apply, with what fixes each one.
     *
     * @param  list<Check>  $checks
     * @return list<array{id: string, state: string, title: string, explanation: string, fix: string|null}>
     */
    protected function checkRows(array $checks): array
    {
        $rows = [];

        foreach ($checks as $check) {
            if ($check->status === CheckStatus::NotApplicable) {
                continue;
            }

            $rows[] = [
                'id' => $check->id->value,
                'state' => match ($check->status) {
                    CheckStatus::Passed => 'ok',
                    CheckStatus::Warning => 'warning',
                    default => 'error',
                },
                'title' => $check->id->title()->localized(),
                'explanation' => PathMask::mask($check->explanation->localized()),
                'fix' => $check->fix?->value,
            ];
        }

        return $rows;
    }
}
