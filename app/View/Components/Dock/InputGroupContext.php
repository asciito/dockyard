<?php

namespace App\View\Components\Dock;

/**
 * What a <dock:input.group> shares with its parts, through `@aware`.
 *
 * The prefix and the suffix are part of the input's description, so a
 * screen reader says «https:// … .localhost». The suffix renders after the
 * input, too late for the input to point at it: instead the input points at
 * one hidden summary of every affix, which the group writes at the end.
 */
final class InputGroupContext
{
    /**
     * @var list<string>
     */
    private array $affixes = [];

    private ?string $inputId = null;

    private string $size = 'md';

    public function addAffix(string $text): void
    {
        $text = trim($text);

        if ($text !== '') {
            $this->affixes[] = $text;
        }
    }

    /**
     * Connects the group's input and returns the id of the affixes summary,
     * which describes it.
     */
    public function connect(string $inputId, string $size): string
    {
        $this->inputId = $inputId;
        $this->size = $size;

        return $this->summaryId();
    }

    public function hasInput(): bool
    {
        return $this->inputId !== null;
    }

    public function summaryId(): string
    {
        return $this->inputId.'-affixes';
    }

    public function summary(): string
    {
        return implode(' ', $this->affixes);
    }

    /**
     * The group takes the height of its input's size: the border is the
     * group's, so the parts inside stretch to fill it.
     */
    public function heightClass(): string
    {
        return ControlSize::from($this->size)->heightClass();
    }
}
