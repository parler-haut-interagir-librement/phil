<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Override;
use Phil\CommerceBundle\Application\ChannelMethods;
use Phil\CommerceBundle\Application\Port\OrderProcessor;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\CartIssueKind;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

/**
 * The core's order processor for delivery: one shipping adjustment for the method the order chose, labelled as the
 * method — zero when it is free —, or none when no method is chosen or the chosen one no longer serves the order.
 * A method of the store that no longer serves the order also leaves the core's issue on it, which keeps it from being
 * placed without its charge, until the method serves it again or another is chosen.
 *
 * It runs after the catalogue's promotions it reads, and before the core's `TaxOrderProcessor`.
 */
final readonly class ShippingProcessor implements OrderProcessor
{
    public function __construct(
        private DeliveryOptions $options,
        private ?ChannelMethods $channelMethods = null,
    ) {
    }

    #[Override]
    public function process(Order $order): void
    {
        $method = $this->options->chosen($order);

        $order->replaceAdjustments(AdjustmentType::Shipping, $method instanceof DeliveryMethod
            ? [Adjustment::of(AdjustmentType::Shipping, $method->label, $this->options->costFor($method, $order))]
            : []);

        $withdrawn = $this->options->withdrawn($order);

        if ($withdrawn instanceof DeliveryMethod) {
            $order->raise(CartIssue::deliveryMethodWithdrawn($withdrawn->code));
        } elseif ($method instanceof DeliveryMethod && ($this->channelMethods?->offersDelivery($order->channel(), $method->code) ?? true)) {
            // The core raises the same issue for a method the order's channel does not offer: that one stays.
            $order->resolve(CartIssueKind::DeliveryMethodWithdrawn);
        }
    }
}
