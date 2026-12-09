<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * What a code is checked against: the items paid for, in one currency, who pays, and whether it is their first
 * purchase — which the application knows, the coupons do not.
 */
final readonly class Purchase
{
    /**
     * @param list<Item>  $items         the items paid for, each in the purchase's currency
     * @param string|null $customer      the stable identifier of who pays; `null` for a guest
     * @param bool        $firstPurchase whether the customer never bought before
     */
    public function __construct(
        public Currency $currency,
        public array $items,
        public ?string $customer = null,
        public bool $firstPurchase = false,
    ) {
        foreach ($items as $item) {
            if (!$item->amount->currency->equals($currency)) {
                throw InvalidCoupon::because(\sprintf('The item %s is in %s, the purchase in %s.', $item->reference, $item->amount->currency->code, $currency->code));
            }
        }
    }

    /**
     * What the items the offer covers add up to.
     */
    public function covered(Offer $offer): Money
    {
        $total = Money::zero($this->currency);

        foreach ($this->items as $item) {
            if ($offer->covers($item->reference)) {
                $total = $total->add($item->amount);
            }
        }

        return $total;
    }
}
