<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\CommerceConsignmentBundle\Infrastructure\Returns\ReturnsRestocking;
use Phil\CommerceReturnsBundle\Infrastructure\Logistics\LogisticsRestocking;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\LogicException;

/**
 * Stops the container when both the ledger and the returns module put a returned unit back on the shelf: the stock
 * would count it twice, and the ledger once.
 */
final readonly class SingleRestockingPass implements CompilerPassInterface
{
    /**
     * @throws LogicException when the returns module's `logistics_restocking` is on beside the bundle's
     *                        `returns_restocking`
     */
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ReturnsRestocking::class) || !$container->hasDefinition(LogisticsRestocking::class)) {
            return;
        }

        throw new LogicException('phil_commerce_consignment.returns_restocking and phil_commerce_returns.logistics_restocking both put the units of a return back in stock: turn logistics_restocking off, and give its location to returns_restocking; or set returns_restocking to false to keep the ledger out of returns.');
    }
}
