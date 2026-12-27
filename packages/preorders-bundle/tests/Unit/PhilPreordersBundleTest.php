<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit;

use DateInterval;
use Phil\CommerceBundle\Application\DeferredSales;
use Phil\CommerceBundle\Domain\Deferred\StockCommitment;
use Phil\PreordersBundle\Application\Port\DeferredBilling;
use Phil\PreordersBundle\Application\Port\UnitOfWork;
use Phil\PreordersBundle\Application\Preorders;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Infrastructure\Commerce\CommerceDeferredBilling;
use Phil\PreordersBundle\Infrastructure\Console\ReleaseCommand;
use Phil\PreordersBundle\Infrastructure\Console\RemindCommand;
use Phil\PreordersBundle\Infrastructure\Doctrine\DbalPreorderStore;
use Phil\PreordersBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderSchemaListener;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use Phil\PreordersBundle\PhilPreordersBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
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
        self::assertSame([['command' => 'phil:preorders:release', 'description' => 'Brings a release out, tells its buyers and bills their pre-orders']], $container->getDefinition(ReleaseCommand::class)->getTag('console.command'));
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
            new Reference(UnitOfWork::class),
            new Reference(ClockInterface::class),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Definition(DateInterval::class)->setArguments(['P7D']),
            new Definition(DateInterval::class)->setArguments(['P7D']),
            new Definition(DateInterval::class)->setArguments(['P14D']),
            new Definition(DateInterval::class)->setArguments(['PT1H']),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $container->getDefinition(Preorders::class)->getArguments());
        self::assertSame(DoctrineUnitOfWork::class, (string) $container->getAlias(UnitOfWork::class));
        self::assertSame([['channel' => 'phil_preorders']], $container->getDefinition(Preorders::class)->getTag('monolog.logger'));
        self::assertEquals([new Reference('doctrine.orm.entity_manager'), new Reference('doctrine')], $container->getDefinition(DoctrineUnitOfWork::class)->getArguments());
        self::assertEquals([new Reference(Preorders::class)], $container->getDefinition(ReleaseCommand::class)->getArguments());
        self::assertEquals([new Reference(Preorders::class)], $container->getDefinition(RemindCommand::class)->getArguments());
        self::assertSame([['command' => 'phil:preorders:remind', 'description' => 'Reminds the buyers of a release that it locks soon']], $container->getDefinition(RemindCommand::class)->getTag('console.command'));
        self::assertEquals(new Reference(DeferredSales::class), $container->getDefinition(CommerceDeferredBilling::class)->getArgument(0));
    }

    public function testTheNoticePeriod(): void
    {
        $period = $this->load([['notice_period' => 'P1DT12H']])->getDefinition(Preorders::class)->getArgument(5);

        self::assertInstanceOf(Definition::class, $period);
        self::assertSame(DateInterval::class, $period->getClass());
        self::assertSame(['P1DT12H'], $period->getArguments());
    }

    public function testTheReminders(): void
    {
        $arguments = $this->load([['reminder_interval' => 'P3D', 'reminder_lead' => 'P1M', 'notice_retry' => 'PT2H']])->getDefinition(Preorders::class)->getArguments();

        self::assertEquals([
            new Definition(DateInterval::class)->setArguments(['P3D']),
            new Definition(DateInterval::class)->setArguments(['P1M']),
            new Definition(DateInterval::class)->setArguments(['PT2H']),
        ], \array_slice($arguments, 6, 3));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function badPeriods(): iterable
    {
        foreach (['notice_period' => 'notice period', 'reminder_interval' => 'reminder interval', 'reminder_lead' => 'reminder lead', 'notice_retry' => 'notice retry'] as $key => $label) {
            yield $key.', not a duration' => [$key, 'one day', $label];
            yield $key.', not text' => [$key, 1, $label];
            yield $key.', empty' => [$key, '', $label];
        }
    }

    #[DataProvider('badPeriods')]
    public function testADurationIsAnIsoDuration(string $key, mixed $period, string $label): void
    {
        try {
            $this->load([[$key => $period]]);
            self::fail('The duration was taken.');
        } catch (InvalidConfigurationException $invalidConfigurationException) {
            self::assertStringContainsString(\sprintf('The %s ', $label), $invalidConfigurationException->getMessage());
            self::assertStringContainsString(' is not an ISO 8601 duration such as "P1D".', $invalidConfigurationException->getMessage());
        }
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
