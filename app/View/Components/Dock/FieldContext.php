<?php

namespace App\View\Components\Dock;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\View\ComponentAttributeBag;

/**
 * What a <dock:field> shares with the control inside it, through `@aware`.
 *
 * Blade renders a component's slot before the component's own view, so the
 * control connects first: it settles its id and the key of its errors. The
 * field's view comes after and points its label, description and error at
 * that control.
 */
final class FieldContext
{
    private ?string $controlId = null;

    private ?string $controlKey = null;

    /**
     * Base of the ids of the description and the error when no control connects.
     */
    private readonly string $fallbackId;

    public function __construct(
        private readonly ?string $name,
        private readonly bool $hasDescription,
    ) {
        $this->fallbackId = ControlId::random();
    }

    /**
     * Connects the native control of the field and returns the attributes
     * that tie it to the label, the description and the error.
     *
     * @param  list<string>  $describedBy  ids that describe the control before the field's own (an input group's affixes)
     * @return array{id: string, aria-describedby?: string, aria-invalid?: string}
     */
    public function connect(ComponentAttributeBag $native, array $describedBy = []): array
    {
        $this->controlId = ControlId::of($native);
        $this->controlKey = ControlId::key($native);

        if ($this->hasDescription) {
            $describedBy[] = $this->descriptionId();
        }

        $attributes = ['id' => $this->controlId];

        if ($this->error() !== null) {
            $describedBy[] = $this->errorId();
            $attributes['aria-invalid'] = 'true';
        }

        if ($describedBy !== []) {
            $attributes['aria-describedby'] = implode(' ', $describedBy);
        }

        return $attributes;
    }

    public function controlId(): ?string
    {
        return $this->controlId;
    }

    public function descriptionId(): string
    {
        return ($this->controlId ?? $this->fallbackId).'-description';
    }

    public function errorId(): string
    {
        return ($this->controlId ?? $this->fallbackId).'-error';
    }

    /**
     * The first validation error of the field: under its `name`, or else
     * under the key of its control.
     */
    public function error(): ?string
    {
        $key = $this->name ?? $this->controlKey;

        if ($key === null) {
            return null;
        }

        $errors = View::shared('errors');

        if (! $errors instanceof ViewErrorBag) {
            return null;
        }

        $message = $errors->first($key);

        return $message === '' ? null : $message;
    }
}
