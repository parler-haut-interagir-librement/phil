<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Application;

use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceCatalogBundle\Application\Contract\ProductCosts;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommercePromotionsBundle\Domain\Promotion\MarginFloorAction;
use Phil\CommercePromotionsBundle\Domain\ValueObject\MarginBreach;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * The least margin a line keeps once its promotions are stacked (LS-08). The margin is on the price, as a shop reads
 * it: a floor of 20 % on units that cost 8.00 is 10.00, `cost / (1 − margin)`, rounded up to the minor unit.
 *
 * Only a product line whose cost the catalogue knows, in the order's currency, has a floor: without a cost, nothing is
 * known of its margin and its discounts stay. A line already priced under its floor gets no discount when the floor
 * refuses, and is named among the breaches when it warns.
 */
final readonly class MarginFloor
{
    private const int MILLION = 1_000_000;

    /**
     * @param int $margin the least margin on the discounted price, in parts per million: 200000 for 20 %
     */
    public function __construct(
        private ProductCosts $costs,
        private int $margin,
        private MarginFloorAction $action = MarginFloorAction::Warn,
    ) {
        if ($margin < 0 || $margin >= self::MILLION) {
            throw InvalidValue::because(\sprintf('A margin floor is 0 to 999999 parts per million; %d is refused.', $margin));
        }
    }

    /**
     * The lines the order's promotions take below the floor, whatever the floor does about it.
     *
     * @return list<MarginBreach>
     */
    public function breaches(Order $order): array
    {
        $breaches = [];
        $adjustments = $order->adjustments(AdjustmentType::Promotion);

        foreach ($order->lines() as $line) {
            $cost = $this->costOf($order, $line);

            if (!$cost instanceof Money) {
                continue;
            }

            $discounts = array_filter($adjustments, static fn (Adjustment $adjustment): bool => $adjustment->line?->equals($line->reference) ?? false);
            $discounted = Money::sum($line->subtotal(), ...array_map(static fn (Adjustment $adjustment): Money => $adjustment->amount, $discounts));
            $floor = $this->floorOf($cost);

            if ($discounted->isLessThan($line->subtotal()) && $discounted->isLessThan($floor)) {
                $breaches[] = new MarginBreach($line->reference, $discounted, $floor, $cost);
            }
        }

        return $breaches;
    }

    /**
     * The promotions' adjustments, cut back when the floor refuses: on each line, every discount keeps what the ones
     * before it left above the floor, and one left with nothing is dropped. Unchanged when the floor warns.
     *
     * @param list<Adjustment> $adjustments the promotions' adjustments, in the order they were given
     *
     * @return list<Adjustment>
     */
    public function enforce(Order $order, array $adjustments): array
    {
        if (MarginFloorAction::Refuse !== $this->action) {
            return $adjustments;
        }

        foreach ($order->lines() as $line) {
            $cost = $this->costOf($order, $line);

            if (!$cost instanceof Money) {
                continue;
            }

            $room = $line->subtotal()->subtract($this->floorOf($cost));

            foreach ($adjustments as $index => $adjustment) {
                if (!($adjustment->line?->equals($line->reference) ?? false)) {
                    continue;
                }

                $discount = $adjustment->amount->negate();
                $kept = $room->isPositive() ? ($discount->isGreaterThan($room) ? $room : $discount) : Money::zero($discount->currency);
                $room = $room->subtract($kept);

                if ($kept->isPositive()) {
                    $adjustments[$index] = Adjustment::of($adjustment->type, $adjustment->label, $kept->negate(), $adjustment->line, $adjustment->neutral, $adjustment->origin);
                } else {
                    unset($adjustments[$index]);
                }
            }
        }

        return array_values($adjustments);
    }

    /**
     * What the line's units cost, when it is a product whose cost is known in the order's currency.
     */
    private function costOf(Order $order, OrderLine $line): ?Money
    {
        if (ProductSellables::TYPE !== $line->reference->type) {
            return null;
        }

        $unit = $this->costs->costOf($line->reference->id);

        return $unit instanceof Money && $unit->currency->equals($order->currency) && $unit->isPositive() ? $unit->multiply($line->quantity) : null;
    }

    /**
     * The least the line may come to: its cost over the share of the price that is not margin, rounded up.
     */
    private function floorOf(Money $cost): Money
    {
        $share = self::MILLION - $this->margin;

        return Money::of(intdiv($cost->minorUnits * self::MILLION + $share - 1, $share), $cost->currency);
    }
}
