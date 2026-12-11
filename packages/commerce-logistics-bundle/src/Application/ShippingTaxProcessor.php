<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Override;
use Phil\CommerceBundle\Application\Port\OrderProcessor;
use Phil\CommerceBundle\Application\Port\TaxRateResolver;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;
use Phil\Money\Money;
use Phil\Tax\MultiRateTaxCalculator;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;

/**
 * Taxes the delivery the order is charged, after the core's `TaxOrderProcessor`: GST and QST apply to delivery the
 * seller charges as they apply to the goods it carries. The charge is shared among the tax categories of the lines
 * that ship, in proportion to their taxed bases, and each share is taxed with its category's rates in the order's
 * zone: delivery of a book and a game pays QST only on the game's share. Its adjustments carry no line, are labelled
 * with the rate's code and come from `shipping`.
 *
 * Lines that do not ship — a download, a service — take no share. When every shipped line is free, the charge
 * follows the first shipped line's category. Prices that include the taxes have them taken out, as for the lines, and
 * the rates the order's tax exemption lifts are dropped while it holds.
 *
 * Revenu Québec, interpretation 00-0112425 (2001-02-19), and the CRA, GST/HST interpretation 52333 (2004-08-03): the
 * delivery a seller charges takes the tax status of the goods, and one charge for goods of several statuses is shared
 * by a reasonable method applied consistently (LTVQ, s. 53), the goods' value being one.
 */
final readonly class ShippingTaxProcessor implements OrderProcessor
{
    public const string ORIGIN = 'shipping';

    public function __construct(
        private TaxRateResolver $rates,
        private LineShipping $lineShipping = new EveryLineShipping(),
        private MultiRateTaxCalculator $calculator = new MultiRateTaxCalculator(),
        private ?ClockInterface $clock = null,
    ) {
    }

    #[Override]
    public function process(Order $order): void
    {
        $kept = array_filter($order->adjustments(AdjustmentType::Tax), static fn (Adjustment $tax): bool => self::ORIGIN !== $tax->origin);
        $order->replaceAdjustments(AdjustmentType::Tax, [...$kept, ...$this->shippingTaxes($order)]);
    }

    /**
     * @return list<Adjustment>
     */
    private function shippingTaxes(Order $order): array
    {
        $zone = $order->taxZone();
        $charge = Money::zero($order->currency);

        foreach ($order->adjustments(AdjustmentType::Shipping) as $shipping) {
            $charge = $charge->add($shipping->amount);
        }

        if (null === $zone || $charge->isZero()) {
            return [];
        }

        $taxes = [];
        $now = ($this->clock ?? Clock::get())->now();

        foreach ($this->shares($order, $charge) as [$category, $share]) {
            $rates = $order->taxRatesDue($this->rates->ratesFor($category, $zone), $now);
            $breakdown = $order->taxIncluded() ? $this->calculator->extract($share, $rates) : $this->calculator->calculate($share, $rates);

            foreach ($breakdown->lines as $taxLine) {
                $taxes[] = Adjustment::of(AdjustmentType::Tax, $taxLine->rate->code, $taxLine->amount, null, $order->taxIncluded(), self::ORIGIN);
            }
        }

        return $taxes;
    }

    /**
     * The charge split by tax category, to the cent: each category's share is its part of the positive bases, rounded
     * down, and the cents left over go to the largest remainders, so that the shares always add up to the charge; a
     * category left without a cent has no share.
     *
     * @return list<array{string, Money}>
     */
    private function shares(Order $order, Money $charge): array
    {
        $bases = $this->basesByCategory($order);

        if ([] === $bases) {
            return [];
        }

        $total = array_sum(array_column($bases, 1));

        if (0 === $total) {
            return [[$bases[0][0], $charge]];
        }

        $sign = $charge->isNegative() ? -1 : 1;
        $units = abs($charge->minorUnits);
        $cents = [];
        $remainders = [];

        foreach ($bases as $index => [, $base]) {
            $cents[$index] = intdiv($units * $base, $total);
            $remainders[$index] = ($units * $base) % $total;
        }

        arsort($remainders);

        foreach (\array_slice(array_keys($remainders), 0, $units - array_sum($cents)) as $index) {
            ++$cents[$index];
        }

        $shares = [];

        foreach ($bases as $index => [$category]) {
            if (0 !== $cents[$index]) {
                $shares[] = [$category, Money::of($sign * $cents[$index], $charge->currency)];
            }
        }

        return $shares;
    }

    /**
     * The taxed base of the shipped lines, in minor units, by tax category, in the order of the lines; a line brought
     * below zero by its promotions counts as zero. Categories are values, not keys: PHP would turn a numeric one into
     * an integer.
     *
     * @return list<array{string, int}>
     */
    private function basesByCategory(Order $order): array
    {
        $bases = [];

        foreach ($order->lines() as $line) {
            if (!$this->lineShipping->ships($line)) {
                continue;
            }

            $base = $line->subtotal()->minorUnits;

            foreach ([AdjustmentType::Option, AdjustmentType::Promotion, AdjustmentType::Proration] as $type) {
                foreach ($order->lineAdjustments($line->reference, $type) as $adjustment) {
                    $base += $adjustment->amount->minorUnits;
                }
            }

            $bases[$line->taxCategory] = [$line->taxCategory, ($bases[$line->taxCategory][1] ?? 0) + max(0, $base)];
        }

        return array_values($bases);
    }
}
