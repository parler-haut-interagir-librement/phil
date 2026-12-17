<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\Contract\DeliveryOptionSource;

/**
 * No delivery to choose, for a store of downloads, tickets or pickup: checkout skips the step.
 */
final readonly class NoDeliveryOptions implements DeliveryOptionSource
{
    #[Override]
    public function for(Order $order): array
    {
        return [];
    }
}
