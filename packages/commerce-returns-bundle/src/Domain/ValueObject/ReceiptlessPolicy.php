<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Domain\ValueObject;

use Phil\CommerceReturnsBundle\Domain\Rma\ReceiptlessMode;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * The shop's rules of returns without a receipt (LS-11): refused unless the shop says otherwise; each unit is worth the
 * lowest price it sold at over the last days, and each customer is held to a number of such returns, and to a value,
 * over a period.
 */
final readonly class ReceiptlessPolicy
{
    private function __construct(
        public ReceiptlessMode $mode,
        public int $priceDays,
        public int $periodDays,
        public ?int $maxReturns,
        public ?int $maxValue,
    ) {
    }

    /**
     * @param int      $priceDays  how many days back the lowest price of a unit is looked for
     * @param int      $periodDays how many days back a customer's returns without a receipt are counted
     * @param int|null $maxReturns how many a customer may ask for over the period; `null` for no bound
     * @param int|null $maxValue   what they may come to over the period, in minor units; `null` for no bound
     */
    public static function of(ReceiptlessMode $mode = ReceiptlessMode::Refused, int $priceDays = 30, int $periodDays = 30, ?int $maxReturns = 1, ?int $maxValue = null): self
    {
        if ($priceDays < 1 || $periodDays < 1 || (null !== $maxReturns && $maxReturns < 1) || (null !== $maxValue && $maxValue < 1)) {
            throw InvalidValue::because("Returns without a receipt look one day or more back for prices and for the customer's returns, and are bounded to one return and one minor unit or more.");
        }

        return new self($mode, $priceDays, $periodDays, $maxReturns, $maxValue);
    }

    public function isEnabled(): bool
    {
        return ReceiptlessMode::Refused !== $this->mode;
    }
}
