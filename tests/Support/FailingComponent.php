<?php

namespace Tests\Support;

use App\Dockyard\Exceptions\DockyardException;
use Livewire\Component;
use RuntimeException;

/**
 * A component whose actions fail as the test needs.
 */
class FailingComponent extends Component
{
    public int $renders = 0;

    public bool $failRender = false;

    public function failUnexpectedly(): void
    {
        throw new RuntimeException('SQLSTATE[HY000]: secret');
    }

    public function failAsDockyard(): void
    {
        throw DockyardException::commandFailed(':name could not be started', 'port is already allocated', ['name' => 'shop']);
    }

    public function failValidation(): void
    {
        $this->validate(['renders' => 'required|integer|min:100']);
    }

    public function failMissing(): void
    {
        abort(404);
    }

    public function poll(): void
    {
        throw new RuntimeException('the poll failed');
    }

    public function render(): string
    {
        $this->renders++;

        if ($this->failRender) {
            throw new RuntimeException('the view failed');
        }

        return '<div>Rendered {{ $renders }}</div>';
    }
}
