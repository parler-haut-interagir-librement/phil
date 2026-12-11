<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\Rma;

/**
 * Whether goods come back without a receipt, and how they are settled then (LS-11).
 */
enum ReceiptlessMode: string
{
    /** A return names its order; none comes back without one. */
    case Refused = 'refused';

    /** Store credit or an exchange only: no money leaves the till for goods nobody can show were bought here. */
    case CreditOrExchange = 'credit_or_exchange';

    /** A refund as well, which the till pays out: no payment of an order can take it back. */
    case Refund = 'refund';

    public function allowsRefund(): bool
    {
        return self::Refund === $this;
    }
}
