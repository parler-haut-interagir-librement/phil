<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Commerce;

use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;

/**
 * Gives up the seats a refund paid back: at each `OrderRefunded` of phil/commerce-bundle, the seats of the order are
 * withdrawn in the order they were taken, each only while what is left of the refund, in its currency, covers its
 * whole fee. The commerce may announce a refund again when it finishes one that was interrupted: it is handled once. The
 * event does not say which line was refunded: a partial refund smaller than a fee keeps every seat, and the organisers
 * withdraw by hand what they meant.
 */
final readonly class SessionRefunds
{
    public function __construct(
        private Programme $programme,
    ) {
    }

    /**
     * @return list<SignUp> the sign-ups withdrawn
     *
     * @phpstan-impure the answer follows the programme, which this call changes
     */
    public function __invoke(OrderRefunded $event): array
    {
        return $this->programme->refund($event->refundId, $event->orderNumber, $event->amount->minorUnits, $event->amount->currency->code);
    }
}
