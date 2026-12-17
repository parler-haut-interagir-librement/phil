<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Logistics;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\DeliveryOptions;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;

/**
 * The delivery methods of `phil/commerce-logistics-bundle` serving the order's tax zone in its currency, by their
 * priority, each with what it costs that order; the logistics module's order processor charges the one chosen.
 */
final readonly class LogisticsDeliveryOptions implements DeliveryOptionSource
{
    public function __construct(
        private DeliveryOptions $options,
    ) {
    }

    #[Override]
    public function for(Order $order): array
    {
        $options = [];

        foreach ($this->options->for($order) as $method) {
            $options[] = DeliveryOption::of($method->code, $method->label, $this->options->costFor($method, $order));
        }

        return $options;
    }
}
