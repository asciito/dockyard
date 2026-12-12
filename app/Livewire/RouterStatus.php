<?php

namespace App\Livewire;

use App\Desktop\Quit;
use App\Dockyard\Dockyard;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\Operations;
use App\Livewire\Concerns\InteractsWithDesktop;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Sidebar widget: Docker + router health with a one-click start/stop.
 */
class RouterStatus extends Component
{
    use InteractsWithDesktop;

    public function toggle(Dockyard $dockyard): void
    {
        $dockyard->isRouterRunningNow()
            ? $this->controlRouter(OperationLabel::StoppingRouter)
            : $this->controlRouter(OperationLabel::StartingRouter);
    }

    public function render(Dockyard $dockyard, Operations $operations, Quit $quit): View
    {
        $docker = $dockyard->isDockerAvailable();
        $quitting = $quit->pending();
        $running = $docker && $dockyard->isRouterRunning();
        $operation = $operations->state(OperationKey::router());
        $busy = $operation->running;

        $detail = match (true) {
            $quitting => __('Quitting: stopping all…'),
            ! $docker => __('Docker is not responding'),
            $busy => __(':operation…', ['operation' => $operation->labelText()]),
            $running => 'Caddy · *.localhost',
            default => __('Stopped'),
        };

        $state = match (true) {
            ! $docker => 'unknown',
            $busy || $quitting => 'busy',
            $running => 'running',
            default => 'stopped',
        };

        return view('livewire.router-status', [
            'state' => $state,
            'detail' => $detail,
            'toggle' => $docker ? $this->toggleButton($running, $busy, $quitting) : null,
            'poll' => $this->pollInterval('5s'),
        ]);
    }

    /**
     * The button that starts or stops the router. While an operation on it
     * runs, it spins; otherwise it spins only while its own click is sent.
     *
     * @return array{icon: string, label: string, loading: true|string, disabled: bool}
     */
    private function toggleButton(bool $running, bool $busy, bool $quitting): array
    {
        return [
            'icon' => $running ? 'stop' : 'play',
            'label' => $running ? __('Stop router') : __('Start router'),
            'loading' => $busy ? true : 'auto',
            'disabled' => $quitting,
        ];
    }
}
