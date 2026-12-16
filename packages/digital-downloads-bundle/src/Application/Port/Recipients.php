<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Application\Port;

use Phil\DigitalDownloadsBundle\Application\Recipient;

/**
 * The address of the buyer of an order, which phil/commerce-bundle does not keep: the application reads it from its
 * customer, its checkout or its guest form.
 */
interface Recipients
{
    /**
     * @param string|null $customer the stable identifier of the order's customer; `null` for a guest
     *
     * @return Recipient|null `null` when the order has no address to deliver to
     */
    public function of(string $order, ?string $customer): ?Recipient;
}
