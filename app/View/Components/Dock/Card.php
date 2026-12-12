<?php

namespace App\View\Components\Dock;

use Closure;
use Illuminate\Support\Str;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * Groups related content on a surface. The card is a <section> named by the
 * title of its `card.header`.
 *
 * Blade renders a component's slot before its own markup, so the card can
 * only learn whether it has a header after the header ran: the header
 * claims the title id through the card's context (CardContext).
 */
class Card extends Component
{
    /**
     * Padding of the card parts for each density.
     *
     * @var array<string, array{header: string, body: string, flush: string, footer: string}>
     */
    private const DENSITIES = [
        'normal' => [
            'header' => 'px-6 pt-6 last:pb-6',
            'body' => 'p-6',
            'flush' => 'py-6',
            'footer' => 'px-6 py-4',
        ],
        'compact' => [
            'header' => 'px-5 pt-5 last:pb-5',
            'body' => 'p-5',
            'flush' => 'py-5',
            'footer' => 'px-5 py-4',
        ],
    ];

    /**
     * What the card shares with its header, read through `@aware`.
     */
    public CardContext $dockCard;

    public function __construct(public string $density = 'normal')
    {
        if (! array_key_exists($density, self::DENSITIES)) {
            throw new InvalidArgumentException("Unknown card density [{$density}]. Use normal or compact.");
        }

        $this->dockCard = new CardContext('card-title-'.Str::lower(Str::random(8)));
    }

    /**
     * Padding of a card part for the density of the card around it.
     */
    public static function padding(string $density, string $part): string
    {
        return self::DENSITIES[$density][$part]
            ?? throw new InvalidArgumentException("Unknown card part [{$part}] or density [{$density}].");
    }

    /**
     * Side padding of the first and last cells of a table. In a flush card
     * body they take the card's padding, so the table lines up with the
     * header; anywhere else the table's edges are the content's edges.
     *
     * @param  ?string  $density  the density of the card around the table, if any
     * @param  bool  $flush  whether the card body around the table is flush
     */
    public static function tableEdges(?string $density, bool $flush): string
    {
        if ($density === null || ! $flush) {
            return 'first:ps-0 last:pe-0';
        }

        if ($density === 'compact') {
            return 'first:ps-5 last:pe-5';
        }

        return 'first:ps-6 last:pe-6';
    }

    public function render(): Closure
    {
        return fn (): string => <<<'BLADE'
            <section
                {{ $attributes->merge(['aria-labelledby' => $dockCard->labelledBy()])->class('rounded-xl border border-subtle bg-surface') }}
            >{{ $slot }}</section>
            BLADE;
    }
}
