<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain;

use Phil\PreordersBundle\Domain\Exception\InvalidPreorder;

/**
 * A line of a pre-order: what is bought, by the value of its commerce sellable reference, how many, and when it may be
 * delivered.
 */
final readonly class PreorderLine
{
    public const int MAX_REFERENCE = 255;

    /**
     * @throws InvalidPreorder
     */
    public function __construct(
        public string $reference,
        public int $quantity,
        public Delivery $delivery,
    ) {
        if ('' === $reference || \strlen($reference) > self::MAX_REFERENCE) {
            throw InvalidPreorder::because(\sprintf('A pre-order line names what it buys in 1 to %d bytes.', self::MAX_REFERENCE));
        }

        if ($quantity < 1) {
            throw InvalidPreorder::because(\sprintf('The line %s of a pre-order buys at least one, not %d.', $reference, $quantity));
        }
    }
}
