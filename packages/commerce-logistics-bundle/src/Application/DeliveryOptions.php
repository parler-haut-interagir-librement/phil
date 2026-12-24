<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Application\Contract\DeliveryEligibility;
use Phil\CommerceLogisticsBundle\Application\Contract\LineShipping;
use Phil\CommerceLogisticsBundle\Domain\Delivery\DeliveryExclusion;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;
use Phil\CommerceLogisticsBundle\Domain\Repository\DeliveryMethodRepository;
use Phil\Money\Money;

/**
 * The delivery methods an order may choose from, and what each costs it.
 *
 * A method serving the order is offered unless a `DeliveryEligibility` says one of its lines that ship rules it out:
 * `exclusions()` names those methods with the lines that exclude them, and a method comes back once its last
 * excluding line leaves the order. A line that does not ship — a workshop, a download — excludes nothing.
 */
final readonly class DeliveryOptions
{
    public function __construct(
        private DeliveryMethodRepository $methods,
        private DeliveryEligibility $eligibility = new AnyDeliveryEligibility(),
        private LineShipping $lineShipping = new EveryLineShipping(),
    ) {
    }

    /**
     * @return list<DeliveryMethod> the methods serving the order's tax zone in its currency that none of its lines
     *                              rules out, by priority
     */
    public function for(Order $order): array
    {
        $lines = $this->shippingLines($order);

        return array_values(array_filter($this->serving($order), fn (DeliveryMethod $method): bool => [] === $this->excluding($method, $lines)));
    }

    /**
     * @return list<DeliveryExclusion> the methods serving the order that some of its lines rule out, by priority, each
     *                                 with those lines
     */
    public function exclusions(Order $order): array
    {
        $lines = $this->shippingLines($order);
        $exclusions = [];

        foreach ($this->serving($order) as $method) {
            $excluding = $this->excluding($method, $lines);

            if ([] !== $excluding) {
                $exclusions[] = new DeliveryExclusion($method, $excluding);
            }
        }

        return $exclusions;
    }

    /**
     * The method the order chose, if it still serves it.
     */
    public function chosen(Order $order): ?DeliveryMethod
    {
        $code = $order->deliveryMethod();

        return array_find($this->for($order), static fn (DeliveryMethod $method): bool => $method->code === $code);
    }

    /**
     * The method of the store the order chose that no longer serves it: withdrawn, of another zone or currency, or ruled
     * out by a line. A code the store does not know is the application's own, and is not judged here.
     */
    public function withdrawn(Order $order): ?DeliveryMethod
    {
        $code = $order->deliveryMethod();

        return null === $code || $this->chosen($order) instanceof DeliveryMethod ? null : $this->methods->findMethod($code);
    }

    /**
     * What a method costs the order: free once its lines, after their promotions, reach the method's threshold.
     */
    public function costFor(DeliveryMethod $method, Order $order): Money
    {
        return $method->costFor($order->itemsTotal()->add($order->adjustmentsTotal(AdjustmentType::Promotion)));
    }

    /**
     * @return array<int, DeliveryMethod> by priority, keyed as the repository gave them
     */
    private function serving(Order $order): array
    {
        return array_filter($this->methods->activeMethods(), static fn (DeliveryMethod $method): bool => $method->serves($order->taxZone(), $order->currency));
    }

    /**
     * @return array<int, OrderLine> keyed as the order gave them
     */
    private function shippingLines(Order $order): array
    {
        return array_filter($order->lines(), $this->lineShipping->ships(...));
    }

    /**
     * @param array<int, OrderLine> $lines
     *
     * @return list<OrderLine> the lines that rule the method out
     */
    private function excluding(DeliveryMethod $method, array $lines): array
    {
        return array_values(array_filter($lines, fn (OrderLine $line): bool => $this->eligibility->excludes($method, $line)));
    }
}
