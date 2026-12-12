<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application;

use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\ManualDiscount;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommercePosBundle\Domain\Exception\PosRefused;
use Phil\CommercePosBundle\Domain\ValueObject\DiscountLabel;

/**
 * The discount labels the scanner reads at the register, declared by the application. A code the scanner reads is
 * either a label, applied to the cart, or something else — a product's barcode — that the till looks up itself.
 */
final readonly class DiscountLabels
{
    /** @var array<string, DiscountLabel> */
    private array $labels;

    /**
     * @param iterable<DiscountLabel> $labels
     */
    public function __construct(
        private OrderModifier $modifier,
        iterable $labels,
    ) {
        $byCode = [];

        foreach ($labels as $label) {
            $byCode[$label->code] = $label;
        }

        $this->labels = $byCode;
    }

    /**
     * @return DiscountLabel|null the label the code is, or null for any other code
     */
    public function read(string $scanned): ?DiscountLabel
    {
        return $this->labels[DiscountLabel::normalized($scanned)] ?? null;
    }

    /**
     * Applies the label the code is to a line of the cart — the item it is stuck on —, or to the whole cart.
     *
     * @param string $by the stable identifier of the cashier who scanned it
     *
     * @return DiscountLabel|null the label applied, or null when the code is not a label and nothing was applied
     */
    public function apply(Order $order, string $scanned, string $by, ?SellableReference $line = null): ?DiscountLabel
    {
        $label = $this->read($scanned);

        if (!$label instanceof DiscountLabel) {
            return null;
        }

        $discount = $label->discount($order, $by, $line);

        if (array_any($order->manualDiscounts(), static fn (ManualDiscount $granted): bool => $granted->key === $discount->key)) {
            throw PosRefused::labelAlreadyApplied($label->code, $order->number);
        }

        $this->modifier->grantManualDiscount($order, $discount);

        return $label;
    }
}
