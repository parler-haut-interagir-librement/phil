<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\Money\Money;

/**
 * What the cash refunds of one payment come to together: each rounds on its own, so that several may give the customer a
 * few cents more, or less, than one refund of the same amount would.
 */
final readonly class CashRefunds
{
    /**
     * @param Money $refunded what was refunded, to the cent
     * @param Money $given    the cash that left the drawer for it
     * @param Money $atOnce   the cash one refund of the whole would have given
     */
    public function __construct(
        public Money $refunded,
        public Money $given,
        public Money $atOnce,
    ) {
    }

    /**
     * The cash given beyond what one refund would have given; negative when the customer got less.
     */
    public function difference(): Money
    {
        return $this->given->subtract($this->atOnce);
    }
}
