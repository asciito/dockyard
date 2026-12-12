<?php

namespace App\View\Components\Dock;

/**
 * What a <dock:card> shares with its header, through `@aware`.
 *
 * Blade renders a component's slot before its own markup, so the card can
 * only learn whether it has a header after the header ran: the header
 * claims the card's title id, and the card's markup, which comes after,
 * points `aria-labelledby` at it only if it was claimed.
 */
final class CardContext
{
    private bool $titleClaimed = false;

    public function __construct(private readonly string $titleId) {}

    /**
     * Gives the card header the id its title must carry.
     */
    public function claimTitleId(): string
    {
        $this->titleClaimed = true;

        return $this->titleId;
    }

    /**
     * The id of the title that names the card, if a header claimed it.
     */
    public function labelledBy(): ?string
    {
        return $this->titleClaimed ? $this->titleId : null;
    }
}
