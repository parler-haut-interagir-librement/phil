<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * What the instruments of one kind, origin and currency held at a moment: `outstanding` still spendable, `expired` on
 * cards past their expiry and not voided, held by `instruments` instruments.
 */
final readonly class LiabilityLine
{
    public function __construct(
        public Currency $currency,
        public InstrumentKind $kind,
        public ?GiftCardOrigin $origin,
        public Money $outstanding,
        public Money $expired,
        public int $instruments,
    ) {
    }
}
