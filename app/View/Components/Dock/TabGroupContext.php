<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;

/**
 * What a <dock:tab.group> shares with its tabs and panels, through `@aware`.
 *
 * The ids that tie a tab to its panel come from the group's binding and the
 * tab's name, so they stay the same between Livewire renders: a morph keeps
 * the focused tab instead of replacing it. Blade renders the group's slot
 * before the group itself, so every tab has registered its name by the time
 * the group's markup needs the list.
 */
final class TabGroupContext
{
    private ?string $prefix = null;

    /**
     * @var list<string>
     */
    private array $tabNames = [];

    /**
     * @param  Closure(): ComponentAttributeBag  $attributes
     */
    public function __construct(private readonly Closure $attributes) {}

    /**
     * Adds a tab to the group. The first tab is the one shown when the
     * binding names none of them.
     */
    public function addTab(string $name): void
    {
        if (in_array($name, $this->tabNames, true)) {
            throw new InvalidArgumentException("A tab group cannot have two tabs named [{$name}].");
        }

        $this->tabNames[] = $name;
    }

    /**
     * @return list<string>
     */
    public function tabNames(): array
    {
        return $this->tabNames;
    }

    public function tabId(string $name): string
    {
        return $this->prefix().'-tab-'.$this->idPart($name);
    }

    public function panelId(string $name): string
    {
        return $this->prefix().'-panel-'.$this->idPart($name);
    }

    /**
     * Base of the ids: the group's `id`, or else the id derived from its
     * binding (ControlId), or a random one when it binds nothing.
     */
    private function prefix(): string
    {
        return $this->prefix ??= ControlId::of(($this->attributes)());
    }

    private function idPart(string $value): string
    {
        return preg_replace('/[^A-Za-z0-9_-]+/', '-', $value);
    }
}
