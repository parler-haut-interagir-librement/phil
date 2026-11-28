<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Functional\DbalBus;

use Override;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Records, in the parameter {@see self::PARAMETER}, the service ids of the middleware of the default bus, in the order
 * Messenger runs them.
 */
final class RecordBusMiddleware implements CompilerPassInterface
{
    public const string PARAMETER = 'test.default_bus_middleware';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $middleware = $container->getDefinition('messenger.bus.default')->getArgument(0);
        $ids = [];

        if ($middleware instanceof IteratorArgument) {
            foreach ($middleware->getValues() as $reference) {
                if ($reference instanceof Reference) {
                    $ids[] = (string) $reference;
                }
            }
        }

        $container->setParameter(self::PARAMETER, $ids);
    }
}
