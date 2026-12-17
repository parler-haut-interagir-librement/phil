<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Psr\Clock\ClockInterface;

/**
 * Forgets the email and shipping addresses buyers gave at checkout once the configured retention after the
 * placement is over; the orders keep their lines, totals and payments, which accounting needs.
 */
final readonly class GuestDetailsRetention
{
    public function __construct(
        private CheckoutRepository $checkouts,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private int $retentionDays = 365,
    ) {
    }

    /**
     * @param positive-int $limit
     *
     * @return int the checkouts forgotten
     */
    public function forget(int $limit = 500): int
    {
        $now = $this->clock->now();
        $due = $this->checkouts->placedBefore($now->modify(\sprintf('-%d days', $this->retentionDays)), $limit);

        foreach ($due as $checkout) {
            $checkout->forget($now);
        }

        $this->work->commit();

        return \count($due);
    }
}
