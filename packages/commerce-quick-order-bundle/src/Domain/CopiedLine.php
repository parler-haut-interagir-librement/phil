<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * What became of one line copied from a shopping list to another.
 */
final readonly class CopiedLine
{
    public function __construct(
        public SellableReference $reference,
        public CopyOutcome $outcome,
    ) {
    }
}
