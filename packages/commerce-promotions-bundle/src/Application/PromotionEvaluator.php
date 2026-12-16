<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommercePromotionsBundle\Application\Contract\CustomerOwnership;
use Phil\CommercePromotionsBundle\Domain\Contract\PromotionRepository;
use Phil\CommercePromotionsBundle\Domain\Model\Promotion;
use Phil\CommercePromotionsBundle\Domain\Model\PromotionCode;
use Phil\CommercePromotionsBundle\Domain\Promotion\PromotionAction;
use Phil\CommercePromotionsBundle\Domain\ValueObject\BundleGroup;
use Phil\Money\Money;

/**
 * Which promotions an order gets, and the discounts they give, line by line.
 *
 * Promotions are tried in the order `PromotionOrder` sets. One applies when its conditions hold for the order's
 * channel, customer group, currency and moment, its code was entered if it asks for one, the customer has uses left
 * and owns what it asks for, no promotion it is incompatible with applied before it, and its eligible lines reach its
 * minimum. **Discounts never take a line below zero**: each comes off what the promotions before it left. **An
 * exclusive promotion that gives something is the only one the order gets**: the first in order sets aside those tried
 * before it as well as those after it, and gives what it gives on the lines as they are, before any promotion.
 *
 * Each discount stays on its own line, a bundle's included, and keeps its origin — `promotion:<code>`, and
 * `promotion:<code>:<promotion code>` when a code unlocked it —, so that what a placed order got is read from the
 * order itself. A free shipping gives a neutral adjustment of zero on the order, which `FreeShippingProcessor` turns
 * into the waiver of the delivery charge. Codes are matched whatever their case, as a buyer types them from a flyer,
 * and each code entered is looked up once per evaluation.
 *
 * A buy X, get Y discounts the units of its second list the order already holds; `owedGifts()` says how many more it
 * would give, for the application to add them as a gift line (`PromotionGifts`).
 */
final readonly class PromotionEvaluator
{
    /** The start of the origin of every discount a promotion gives. */
    public const string ORIGIN = 'promotion:';

    public function __construct(
        private PromotionRepository $promotions,
        private ?PromotionTexts $texts = null,
        private ?CustomerOwnership $ownership = null,
        private ?ProductRepository $products = null,
    ) {
    }

    /**
     * @return list<array{promotion: Promotion, code: ?PromotionCode, adjustments: non-empty-list<Adjustment>}>
     */
    public function evaluate(Order $order, DateTimeImmutable $at): array
    {
        return $this->walk($order, $at)[0];
    }

    /**
     * The units each buy X, get Y would still give, beyond those of its second list the order holds: the promotions
     * weighed as `evaluate()` weighs them, in their order, an exclusive one alone.
     *
     * @return list<array{promotion: Promotion, skus: non-empty-list<string>, quantity: positive-int}>
     */
    public function owedGifts(Order $order, DateTimeImmutable $at): array
    {
        return $this->walk($order, $at)[1];
    }

    /**
     * @return array{list<array{promotion: Promotion, code: ?PromotionCode, adjustments: non-empty-list<Adjustment>}>, list<array{promotion: Promotion, skus: non-empty-list<string>, quantity: positive-int}>}
     */
    private function walk(Order $order, DateTimeImmutable $at): array
    {
        $entered = $this->enteredCodes($order);
        $lines = $order->lines();
        $channel = $order->channel();
        $customerGroup = $order->customerGroup();
        $customer = $order->customer();
        $currency = $order->currency;
        $subtotals = [];

        foreach ($lines as $line) {
            $subtotals[$line->reference->value()] = $line->subtotal();
        }

        $left = $subtotals;

        $candidates = array_filter($this->promotions->active(), static fn (Promotion $promotion): bool => $promotion->appliesTo($channel, $customerGroup, $currency, $at));
        $labels = $this->texts?->of($candidates);
        $applied = [];
        $owed = [];

        foreach (PromotionOrder::sort($candidates) as $promotion) {
            $code = $this->codeFor($promotion, $entered);

            if (($promotion->requiresCode && !$code instanceof PromotionCode) || !$this->servesCustomer($promotion, $customer)) {
                continue;
            }

            // An exclusive promotion is weighed alone, on the lines before any promotion: none applied before it stays
            // to clash with it or to lower what it gives.
            if (!$promotion->exclusive && $this->clashes($promotion, $applied)) {
                continue;
            }

            $unlocking = $promotion->requiresCode ? $code : null;
            $origin = self::ORIGIN.$promotion->code.($unlocking instanceof PromotionCode ? ':'.$unlocking->code : '');
            $worth = $promotion->exclusive ? $subtotals : $left;
            $eligible = $this->eligible($promotion, $lines, $order);
            $gifts = $this->owed($promotion, $eligible, $worth);
            $adjustments = $this->give($promotion, $order, $eligible, $worth, $labels?->label($promotion) ?? $promotion->label(), $origin);

            if ([] === $adjustments) {
                $owed = [...$owed, ...$gifts];

                continue;
            }

            if ($promotion->exclusive) {
                return [[['promotion' => $promotion, 'code' => $unlocking, 'adjustments' => $adjustments]], $gifts];
            }

            $left = $worth;
            $applied[] = ['promotion' => $promotion, 'code' => $unlocking, 'adjustments' => $adjustments];
            $owed = [...$owed, ...$gifts];
        }

        return [$applied, $owed];
    }

    /**
     * The product lines the promotion covers; less, when it excludes them, the products on sale: sold below their
     * base price, or unknown to the catalogue, which cannot tell.
     *
     * @param list<OrderLine> $lines
     *
     * @return list<OrderLine>
     */
    private function eligible(Promotion $promotion, array $lines, Order $order): array
    {
        return array_values(array_filter($lines, function (OrderLine $line) use ($promotion, $order): bool {
            if (ProductSellables::TYPE !== $line->reference->type || !$promotion->coversSku($line->reference->id)) {
                return false;
            }

            if (!$promotion->excludesOnSale) {
                return true;
            }

            $product = $this->products?->find($line->reference->id);

            return $product instanceof Product
                && $product->price->currency->equals($order->currency)
                && !$line->unitPrice->isLessThan($product->price);
        }));
    }

    /**
     * The units of its second list a buy X, get Y would still give: none for another promotion, nor below its minimum.
     *
     * @param list<OrderLine>      $eligible
     * @param array<string, Money> $left
     *
     * @return list<array{promotion: Promotion, skus: non-empty-list<string>, quantity: positive-int}>
     */
    private function owed(Promotion $promotion, array $eligible, array $left): array
    {
        if (PromotionAction::BuyXGetY !== $promotion->action) {
            return [];
        }

        $eligible = $this->inGroups($promotion, $eligible);

        if (!$this->reachesMinimum($promotion, $eligible, $left)) {
            return [];
        }

        [, $get] = $promotion->groups();
        $owed = $this->giftUnits($promotion, $eligible) - $this->units($get, $eligible);

        return $owed > 0 ? [['promotion' => $promotion, 'skus' => $get->skus, 'quantity' => $owed]] : [];
    }

    /**
     * The lines that fill one of the promotion's groups.
     *
     * @param list<OrderLine> $eligible
     *
     * @return list<OrderLine>
     */
    private function inGroups(Promotion $promotion, array $eligible): array
    {
        $groups = $promotion->groups();

        return array_values(array_filter($eligible, static fn (OrderLine $line): bool => array_find($groups, static fn (BundleGroup $group): bool => $group->covers($line->reference->id)) instanceof BundleGroup));
    }

    /**
     * The units a buy X, get Y gives for what the order buys: Y for every X, up to its maximum.
     *
     * @param list<OrderLine> $eligible
     */
    private function giftUnits(Promotion $promotion, array $eligible): int
    {
        [$buy, $get] = $promotion->groups();
        $units = intdiv($this->units($buy, $eligible), $buy->quantity) * $get->quantity;

        return null === $promotion->maximumGifts ? $units : min($units, $promotion->maximumGifts);
    }

    /**
     * @param list<OrderLine> $lines
     */
    private function units(BundleGroup $group, array $lines): int
    {
        $units = 0;

        foreach ($lines as $line) {
            $units += $group->covers($line->reference->id) ? $line->quantity : 0;
        }

        return $units;
    }

    /**
     * What the promotion gives the order, taken off what is left of each line.
     *
     * @param list<OrderLine>      $eligible the lines it covers
     * @param array<string, Money> $left     what each line is worth after the promotions before, lowered by what it gives
     *
     * @return list<Adjustment>
     */
    private function give(Promotion $promotion, Order $order, array $eligible, array &$left, string $label, string $origin): array
    {
        if (PromotionAction::FreeShipping === $promotion->action) {
            return $promotion->waives($order->deliveryMethod()) && $this->reachesMinimum($promotion, $eligible, $left)
                ? [Adjustment::of(AdjustmentType::Promotion, $label, Money::zero($order->currency), neutral: true, origin: $origin)]
                : [];
        }

        $adjustments = [];

        foreach ($this->discounts($promotion, $eligible, $left) as [$line, $discount]) {
            $key = $line->reference->value();
            $discount = $discount->isGreaterThan($left[$key]) ? $left[$key] : $discount;

            if ($discount->isPositive()) {
                $left[$key] = $left[$key]->subtract($discount);
                $adjustments[] = Adjustment::of(AdjustmentType::Promotion, $label, $discount->negate(), $line->reference, origin: $origin);
            }
        }

        return $adjustments;
    }

    /**
     * The promotion and the code an adjustment's origin names, or `null` when another processor gave it.
     *
     * @return array{promotion: string, code: ?string}|null
     */
    public static function originOf(Adjustment $adjustment): ?array
    {
        if (null === $adjustment->origin || !str_starts_with($adjustment->origin, self::ORIGIN)) {
            return null;
        }

        $parts = explode(':', substr($adjustment->origin, \strlen(self::ORIGIN)), 2);

        return ['promotion' => $parts[0], 'code' => $parts[1] ?? null];
    }

    /**
     * Whether the customer may get it: uses left under its limit per customer, and one of the products it asks them
     * to own. A guest gets neither.
     */
    private function servesCustomer(Promotion $promotion, ?string $customer): bool
    {
        if (null === $promotion->perCustomerLimit && [] === $promotion->ownedSkus) {
            return true;
        }

        if (null === $customer) {
            return false;
        }

        if (null !== $promotion->perCustomerLimit && $this->promotions->customerUses($promotion->code, $customer) >= $promotion->perCustomerLimit) {
            return false;
        }

        return [] === $promotion->ownedSkus || (true === $this->ownership?->ownsAny($customer, $promotion->ownedSkus));
    }

    /**
     * @param list<array{promotion: Promotion, code: ?PromotionCode, adjustments: non-empty-list<Adjustment>}> $applied
     */
    private function clashes(Promotion $promotion, array $applied): bool
    {
        return null !== array_find($applied, static fn (array $before): bool => $promotion->isIncompatibleWith($before['promotion']));
    }

    /**
     * @param list<OrderLine>      $eligible
     * @param array<string, Money> $left
     */
    private function reachesMinimum(Promotion $promotion, array $eligible, array $left): bool
    {
        $subtotal = Money::sum(Money::zero($promotion->currency), ...array_map(static fn (OrderLine $line): Money => $left[$line->reference->value()], $eligible));

        return $subtotal->isPositive() && !$subtotal->isLessThan($promotion->minimumSubtotal());
    }

    /**
     * @param list<OrderLine>      $eligible
     * @param array<string, Money> $left     what each line is worth after the promotions before
     *
     * @return list<array{OrderLine, Money}> each eligible line and its discount, before it is capped by what is left
     */
    private function discounts(Promotion $promotion, array $eligible, array $left): array
    {
        if (PromotionAction::BundlePrice === $promotion->action || PromotionAction::BuyXGetY === $promotion->action) {
            $eligible = $this->inGroups($promotion, $eligible);
        }

        if (!$this->reachesMinimum($promotion, $eligible, $left)) {
            return [];
        }

        $worth = array_map(static fn (OrderLine $line): Money => $left[$line->reference->value()], $eligible);
        $subtotal = Money::sum(Money::zero($promotion->currency), ...$worth);

        $amounts = match ($promotion->action) {
            PromotionAction::PercentOff => $this->shareDiscounts($promotion, $worth),
            PromotionAction::FixedUnitPrice => array_map(static fn (OrderLine $line, Money $each): Money => $each->subtract($promotion->amount()->multiply($line->quantity)), $eligible, $worth),
            PromotionAction::BuyXGetY => $this->giftDiscounts($promotion, $eligible),
            PromotionAction::BuyNPayX => array_map(static fn (OrderLine $line): Money => $line->unitPrice->multiply(intdiv($line->quantity, $promotion->buyQuantity) * ($promotion->buyQuantity - $promotion->payQuantity)), $eligible),
            PromotionAction::AmountOff => ($promotion->amount()->isGreaterThan($subtotal) ? $subtotal : $promotion->amount())->allocate(...array_map(static fn (Money $each): int => $each->minorUnits, $worth)),
            default => $this->bundleDiscounts($promotion, $eligible, $left),
        };
        $discounts = [];

        foreach ($eligible as $index => $line) {
            $discounts[] = [$line, $amounts[$index]];
        }

        return $discounts;
    }

    /**
     * A share of each line, spread anew over the lines in proportion to what is left of them when the shares add up
     * past the maximum.
     *
     * @param list<Money> $worth
     *
     * @return list<Money>
     */
    private function shareDiscounts(Promotion $promotion, array $worth): array
    {
        $shares = array_map(static fn (Money $each): Money => self::share($each, $promotion), $worth);
        $maximum = $promotion->maximumDiscount();

        if (!$maximum instanceof Money || !Money::sum(Money::zero($promotion->currency), ...$shares)->isGreaterThan($maximum)) {
            return $shares;
        }

        return $maximum->allocate(...array_map(static fn (Money $each): int => $each->minorUnits, $worth));
    }

    /**
     * The share off the units given, taken from the cheapest lines of the second list first, the earliest on a tie.
     *
     * @param list<OrderLine> $eligible lines on either list
     *
     * @return list<Money> aligned with `$eligible`
     */
    private function giftDiscounts(Promotion $promotion, array $eligible): array
    {
        [, $get] = $promotion->groups();
        $needed = $this->giftUnits($promotion, $eligible);
        $given = [];
        $members = array_filter($eligible, static fn (OrderLine $line): bool => $get->covers($line->reference->id));
        uasort($members, static fn (OrderLine $first, OrderLine $second): int => $first->unitPrice->compare($second->unitPrice));

        foreach ($members as $index => $line) {
            $given[$index] = min($needed, $line->quantity);
            $needed -= $given[$index];
        }

        $zero = Money::zero($promotion->currency);

        return array_map(
            static fn (int $index, OrderLine $line): Money => \array_key_exists($index, $given) ? self::share($line->unitPrice->multiply($given[$index]), $promotion) : $zero,
            array_keys($eligible),
            $eligible,
        );
    }

    /**
     * The promotion's share of an amount, exact to the minor unit.
     */
    private static function share(Money $amount, Promotion $promotion): Money
    {
        return $amount->allocate($promotion->partsPerMillion, 1_000_000 - $promotion->partsPerMillion)[0];
    }

    /**
     * The discount of the complete bundles, spread over the units they take: each group takes its units from its
     * cheapest lines first, the earliest line first on a tie; each line's share is in proportion to what its units in
     * the bundles are worth, never more than what is left of it.
     *
     * @param list<OrderLine>      $eligible lines that fill some group
     * @param array<string, Money> $left
     *
     * @return list<Money> aligned with `$eligible`
     */
    private function bundleDiscounts(Promotion $promotion, array $eligible, array $left): array
    {
        $zero = Money::zero($promotion->currency);
        $groups = $promotion->groups();
        $bundles = \PHP_INT_MAX;

        foreach ($groups as $group) {
            $units = 0;

            foreach ($eligible as $line) {
                $units += $group->covers($line->reference->id) ? $line->quantity : 0;
            }

            $bundles = min($bundles, intdiv($units, $group->quantity));
        }

        $none = array_fill(0, \count($eligible), $zero);

        $taken = $none;

        foreach ($groups as $group) {
            $members = array_filter($eligible, static fn (OrderLine $line): bool => $group->covers($line->reference->id));
            uasort($members, static fn (OrderLine $first, OrderLine $second): int => $first->unitPrice->compare($second->unitPrice));
            $needed = $bundles * $group->quantity;

            foreach ($members as $index => $line) {
                $units = min($needed, $line->quantity);
                $needed -= $units;
                $worth = $line->unitPrice->multiply($units);
                $taken[$index] = $worth->isGreaterThan($left[$line->reference->value()]) ? $left[$line->reference->value()] : $worth;
            }
        }

        $discount = Money::sum($zero, ...$taken)->subtract($promotion->amount()->multiply($bundles));

        return $discount->isPositive() ? $discount->allocate(...array_map(static fn (Money $each): int => $each->minorUnits, $taken)) : $none;
    }

    /**
     * Every code the buyer entered, in uppercase as codes are stored, looked up once.
     *
     * @return list<PromotionCode>
     */
    private function enteredCodes(Order $order): array
    {
        $codes = [];

        foreach (array_unique(array_map(strtoupper(...), $order->codes())) as $entered) {
            $code = $this->promotions->findCode($entered);

            if ($code instanceof PromotionCode) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * @param list<PromotionCode> $entered
     */
    private function codeFor(Promotion $promotion, array $entered): ?PromotionCode
    {
        return array_find($entered, static fn (PromotionCode $code): bool => $code->promotion === $promotion->code && $code->isUsable());
    }
}
