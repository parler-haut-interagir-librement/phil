<?php

declare(strict_types=1);

namespace Phil\CommerceStoredValueBundle\Application;

use DateTimeImmutable;
use Phil\CommerceStoredValueBundle\Domain\Instrument\GiftCardOrigin;
use Phil\CommerceStoredValueBundle\Domain\Instrument\InstrumentKind;
use Phil\Money\Money;

/**
 * The balance one instrument held at a moment, and what tells it apart in a report.
 */
final readonly class InstrumentBalance
{
    public function __construct(
        public InstrumentKind $kind,
        public ?GiftCardOrigin $origin,
        public ?DateTimeImmutable $expiresAt,
        public Money $balance,
    ) {
    }
}
