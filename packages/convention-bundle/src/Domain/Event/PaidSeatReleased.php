<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Event;

use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;

/**
 * A sign-up paid by an order is gone, seated or waiting, while its money is still held: the application decides the
 * refund — phil/commerce-bundle grants one only through a person of the staff. Not dispatched when the order was
 * refunded first.
 */
final readonly class PaidSeatReleased
{
    /**
     * @param non-empty-string $order the number of the order that paid it
     */
    public function __construct(
        public SignUp $signUp,
        public string $order,
        public Fee $fee,
        public ReleaseReason $reason,
    ) {
    }
}
