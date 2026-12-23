<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Functional\App;

use Override;
use Phil\CommerceBundle\Application\Contract\FrozenOrders;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Domain\Model\DeferredSale;

/**
 * Freezes the orders paid in instalments, as a payment plans module would. It reads the deferred sales, a service of
 * the bundle: a holder may depend on what the bundle wires.
 */
final class PaidInInstalments implements FrozenOrders
{
    /** @var array<string, true> */
    public array $active = [];

    public function __construct(private readonly DeferredSales $sales)
    {
    }

    #[Override]
    public function isFrozen(string $orderNumber): bool
    {
        return isset($this->active[$orderNumber]) || $this->sales->find($orderNumber) instanceof DeferredSale;
    }
}
