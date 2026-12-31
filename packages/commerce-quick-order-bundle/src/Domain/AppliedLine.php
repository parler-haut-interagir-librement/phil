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
     * @param int|null     $quantity the units the cart holds of the sellable now, null when refused
     * @param int|null     $asked    the units the line asked for, to fill the form again; null when it gave none
     * @param int|null     $minimum  the fewest units a cart's line may hold of the sellable, null when one is enough
     * @param int|null     $maximum  the most units it may hold of it, null without a limit
     * @param int|null     $step     the units between two quantities it may hold, from the minimum, null when any will do
     * @param list<string> $messages what the rule that refused the quantity tells the buyer, translated
     */
    public function __construct(
        public int $number,
        public string $code,
        public LineOutcome $outcome,
        public LineStatus $status,
        public ?SellableReference $reference = null,
        public ?int $quantity = null,
        public ?int $asked = null,
        public ?int $minimum = null,
        public ?int $maximum = null,
        public ?int $step = null,
        public array $messages = [],
    ) {
    }

    public static function refused(QuickOrderLine $line, ?LineStatus $status = null): self
    {
        return new self($line->number, $line->code, LineOutcome::Refused, $status ?? $line->status, $line->reference(), asked: $line->quantity, minimum: $line->minimum, maximum: $line->maximum, step: $line->step);
    }
}
