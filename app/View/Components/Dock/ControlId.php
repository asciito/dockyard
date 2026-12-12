<?php

namespace App\View\Components\Dock;

use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Component;
use Livewire\Livewire;

/**
 * The ids of the library's controls, modals, radios and tabs, and the
 * validation key of a native form control.
 *
 * An id comes from what the element binds (`wire:model`, `x-model` or
 * `name`) so that it stays the same between Livewire renders. Inside a
 * Livewire component it also carries the component's id, so two components
 * on one page that bind the same property don't share ids; elements that
 * share a binding (the checkboxes of a list) add a hash of their `value`.
 * Without a binding the id is random. A view can always pass its own `id`.
 */
final class ControlId
{
    /**
     * @param  ?string  $kind  what the element is, when it is not a control (`modal`)
     * @param  ?string  $value  the value that tells apart elements sharing a binding
     */
    public static function of(ComponentAttributeBag $attributes, ?string $kind = null, ?string $value = null): string
    {
        $id = $attributes->get('id');

        if (is_string($id) && $id !== '') {
            return $id;
        }

        $binding = self::binding($attributes);

        if ($binding === null) {
            return self::random();
        }

        return self::derive($binding, $kind, $value);
    }

    /**
     * The id of an element bound to `$binding`.
     */
    public static function derive(string $binding, ?string $kind = null, ?string $value = null): string
    {
        $component = Livewire::current();

        $parts = array_filter([
            $component instanceof Component ? $component->getId() : null,
            $kind,
            $binding,
            $value === null ? null : hash('xxh32', $value),
        ], fn (?string $part): bool => $part !== null && $part !== '');

        return 'dock-'.preg_replace('/[^A-Za-z0-9_-]+/', '-', implode('-', $parts));
    }

    /**
     * What the element binds: its `wire:model` (with any modifier), its
     * `x-model`, or else its `name`.
     */
    public static function binding(ComponentAttributeBag $attributes): ?string
    {
        foreach ([self::wireModel($attributes), $attributes->get('x-model'), $attributes->get('name')] as $binding) {
            if (is_string($binding) && $binding !== '') {
                return $binding;
            }
        }

        return null;
    }

    /**
     * The key of the control in the validation errors: what its `wire:model`
     * binds (with any modifier), or else its `name`.
     */
    public static function key(ComponentAttributeBag $native): ?string
    {
        $model = self::wireModel($native);

        if ($model !== null) {
            return $model;
        }

        $name = $native->get('name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public static function random(): string
    {
        return 'dock-'.Str::lower(Str::random(8));
    }

    private static function wireModel(ComponentAttributeBag $attributes): ?string
    {
        $model = $attributes->whereStartsWith('wire:model')->first();

        return is_string($model) && $model !== '' ? $model : null;
    }
}
