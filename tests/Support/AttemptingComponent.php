<?php

namespace Tests\Support;

use App\Livewire\Concerns\InteractsWithDesktop;
use Closure;
use Livewire\Component;

/**
 * A component that runs whatever the test gives it through attempt().
 */
class AttemptingComponent extends Component
{
    use InteractsWithDesktop;

    public static ?Closure $action = null;

    public function run(): void
    {
        $this->attempt(self::$action);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
