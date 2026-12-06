<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Delivery;

use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

/**
 * A delivery method that serves the order but that some of its lines rule out, with those lines: what the cart shows
 * to explain why the envelope is gone — « la figurine exige un colis ».
 */
final readonly class DeliveryExclusion
{
    /**
     * @param non-empty-list<OrderLine> $lines the lines that exclude the method, in the order's order
     */
    public function __construct(
        public DeliveryMethod $method,
        public array $lines,
    ) {
    }
}
