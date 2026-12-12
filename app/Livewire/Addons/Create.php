<?php

namespace App\Livewire\Addons;

use App\Dockyard\Addons\AddonType;
use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Exceptions\PortUnavailableException;
use App\Dockyard\Operations\OperationKey;
use App\Dockyard\Operations\OperationLabel;
use App\Livewire\Concerns\InteractsWithDesktop;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The dialog that adds an add-on. What needs no Docker (the name, the
 * version, the port) is checked here, with its errors on the fields; the
 * add-on itself is created in the background, under its name until it
 * exists (patrones.md#operación-en-curso, point 10).
 */
class Create extends Component
{
    use InteractsWithDesktop;

    /** Opens the dialog, with the type to preselect, if any. */
    public const OPEN = 'add-addon';

    public bool $creating = false;

    public string $newType = 'mysql';

    public string $newName = '';

    public string $newVersion = '';

    public ?int $newPort = null;

    public bool $startAfterCreate = true;

    #[On(self::OPEN)]
    public function open(?string $type = null): void
    {
        $this->resetValidation();
        $this->newType = AddonType::tryFrom((string) $type)->value ?? $this->newType;
        $this->newName = '';
        $this->startAfterCreate = true;
        $this->updatedNewType();
        $this->creating = true;
    }

    /**
     * Offer the type's default version and the first free port for it.
     */
    public function updatedNewType(): void
    {
        $type = $this->type();
        $this->newType = $type->value;
        $this->newVersion = $type->versions()[0];
        $this->newPort = app(Dockyard::class)->suggestAddonPort($type->ports()['main']);
    }

    public function create(Dockyard $dockyard): void
    {
        $this->validate([
            'newType' => ['required', Rule::enum(AddonType::class)],
            'newName' => ['nullable', 'string', 'max:63'],
            'newVersion' => ['required', 'string', 'max:128'],
            'newPort' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);

        $type = $this->type();

        try {
            $name = $dockyard->assertCanCreateAddon($type, $this->newName ?: null, $this->newVersion, $this->newPort ?: null);
        } catch (DockyardException $e) {
            $this->addError($e instanceof PortUnavailableException ? 'newPort' : 'newName', $e->localized());

            return;
        }

        $this->creating = false;

        // Its key is only known once Docker is asked, so the operation goes by
        // its name until the add-on exists.
        $this->operate(OperationKey::addon($name), OperationLabel::Adding, [
            'dockyard:addon',
            "--name={$name}",
            "--tag={$this->newVersion}",
            ...($this->newPort ? ["--port={$this->newPort}"] : []),
            ...($this->startAfterCreate ? ['--start'] : []),
            '--',
            'create',
            $type->value,
        ], subject: $name);

        $this->dispatch(Index::CHANGED);
    }

    public function render(Dockyard $dockyard): View
    {
        $type = $this->type();
        $network = $dockyard->sharedNetwork();
        $suggestedName = $this->creating ? $dockyard->suggestAddonName($type) : '';

        return view('livewire.addons.create', [
            'types' => AddonType::cases(),
            'type' => $type,
            'network' => $network,
            'suggestedName' => $suggestedName,
            'host' => ($this->newName ?: $suggestedName).':'.$type->ports()['main'],
            // The role only tells something when the add-on publishes more than one port.
            'portLabel' => count($type->portLabels()) > 1
                ? __('Port on your Mac (:label)', ['label' => __($type->portLabels()['main'])])
                : __('Port on your Mac'),
        ]);
    }

    private function type(): AddonType
    {
        return AddonType::tryFrom($this->newType) ?? AddonType::MySql;
    }
}
