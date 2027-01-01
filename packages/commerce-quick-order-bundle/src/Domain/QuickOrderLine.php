<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * One line of a preview: what the line asked for, what answers to it, and what the cart would hold once applied. The
 * preview writes nothing; applying checks everything again.
 *
 * Lines that resolve to the same sellable count together: each shows the cart's quantity once all of them apply.
 */
final readonly class QuickOrderLine
{
    /**
     * @param string                  $code        the code as pasted, or the reference's value for a list or an order
     * @param int|null                $quantity    the units asked for, null when the line gives none it can
     * @param list<SellableReference> $candidates  what answers to the code: the one resolved, or those to choose from
     * @param string|null             $description the resolved sellable's description, as the catalogue gives it
     * @param int                     $inCart      the units of the resolved sellable the cart holds now
     * @param int|null                $resulting   the units it would hold, null unless resolved
     * @param int|null                $minimum     the fewest units a cart's line may hold of the resolved sellable, null when one is enough
     * @param int|null                $maximum     the most units it may hold of it, null without a limit
     * @param int|null                $step        the units between two quantities it may hold, from the minimum, null when any will do
     * @param string                  $key         what names the line of a paste in the choices given to `QuickOrder::apply()`: it follows
     *                                             the text of the line, not its number; empty for a list or an order
     */
    public function __construct(
        public int $number,
        public string $code,
        public ?int $quantity,
        public LineStatus $status,
        public array $candidates = [],
        public ?string $description = null,
        public int $inCart = 0,
        public ?int $resulting = null,
        public ?int $minimum = null,
        public ?int $maximum = null,
        public ?int $step = null,
        public string $key = '',
    ) {
    }

    public function reference(): ?SellableReference
    {
        return LineStatus::Resolved === $this->status ? $this->candidates[0] ?? null : null;
    }
}
