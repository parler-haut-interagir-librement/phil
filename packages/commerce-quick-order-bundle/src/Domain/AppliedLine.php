<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * What applying one line did: its outcome, the sellable it touched and the units the cart holds of it now, or the
 * status that kept it out. A refused line never stops the others.
 */
final readonly class AppliedLine
{
    /**
     * @param int|null $quantity the units the cart holds of the sellable now, null when refused
     */
    public function __construct(
        public int $number,
        public string $code,
        public LineOutcome $outcome,
        public LineStatus $status,
        public ?SellableReference $reference = null,
        public ?int $quantity = null,
    ) {
    }

    public static function refused(QuickOrderLine $line, ?LineStatus $status = null): self
    {
        return new self($line->number, $line->code, LineOutcome::Refused, $status ?? $line->status, $line->reference());
    }
}
