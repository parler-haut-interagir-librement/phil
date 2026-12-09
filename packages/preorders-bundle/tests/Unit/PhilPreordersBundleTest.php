<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit;

use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\PreordersBundle\Application\Port\DeferredBilling;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Infrastructure\Commerce\CommerceDeferredBilling;
use Phil\PreordersBundle\Infrastructure\Console\ReleaseCommand;
use Phil\PreordersBundle\Infrastructure\Doctrine\DbalPreorderStore;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderSchemaListener;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use Phil\PreordersBundle\PhilPreordersBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilPreordersBundle::class)]
final class PhilPreordersBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        self::assertTrue($this->load([])->getParameter('phil_preorders.enabled'));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        self::assertFalse($this->load([['enabled' => false]])->getParameter('phil_preorders.enabled'));
    }

    public function testTheDoctrineStoreIsTheDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalPreorderStore::class, (string) $container->getAlias(PreorderStore::class));
        self::assertTrue($container->getAlias(PreorderStore::class)->isPublic());
        self::assertEquals(new Reference('doctrine.dbal.default_connection'), $container->getDefinition(DbalPreorderStore::class)->getArgument(0));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(PreorderSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame(StockCommitment::OnBalance, $container->getDefinition(CommerceDeferredBilling::class)->getArgument(1));
        self::assertSame(CommerceDeferredBilling::class, (string) $container->getAlias(DeferredBilling::class));
        self::assertTrue($container->getDefinition(Preorders::class)->isPublic());
        self::assertSame([['command' => 'phil:preorders:release', 'description' => 'Brings a release out and bills its pre-orders']], $container->getDefinition(ReleaseCommand::class)->getTag('console.command'));
    }

    public function testTheMemoryStoreAndTheStockOnTheOrder(): void
    {
        $container = $this->load([['store' => 'memory', 'connection' => 'shop', 'stock_commitment' => 'on_order']]);

        self::assertSame(InMemoryPreorderStore::class, (string) $container->getAlias(PreorderStore::class));
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryPreorderStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalPreorderStore::class));
        self::assertFalse($container->hasDefinition(PreorderSchemaListener::class));
        self::assertSame(StockCommitment::OnOrder, $container->getDefinition(CommerceDeferredBilling::class)->getArgument(1));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['connection' => 'shop']]);

        self::assertEquals(new Reference('doctrine.dbal.shop_connection'), $container->getDefinition(DbalPreorderStore::class)->getArgument(0));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(PreorderSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testDisabledItRegistersNothing(): void
    {
        self::assertFalse($this->load([['enabled' => false]])->hasDefinition(Preorders::class));
    }

    public function testTheServicesAreWiredTogether(): void
    {
        $container = $this->load([['store' => 'doctrine']]);

        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(PreorderSchemaListener::class)->getArguments());
        self::assertEquals([
            new Reference(PreorderStore::class),
            new Reference(DeferredBilling::class),
            new Reference(ClockInterface::class),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(Preorders::class)->getArguments());
        self::assertEquals([new Reference(Preorders::class)], $container->getDefinition(ReleaseCommand::class)->getArguments());
        self::assertEquals(new Reference(DeferredSales::class), $container->getDefinition(CommerceDeferredBilling::class)->getArgument(0));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_preorders', $this->extension()->getAlias());
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilPreordersBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
