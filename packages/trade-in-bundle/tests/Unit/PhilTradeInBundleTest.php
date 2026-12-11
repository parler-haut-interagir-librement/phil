<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit;

use Phil\CommerceStoredValueBundle\Application\StoreCredits;
use Phil\TradeInBundle\Application\Buylist;
use Phil\TradeInBundle\Application\Port\CreditPayout;
use Phil\TradeInBundle\Application\Port\TradedInStock;
use Phil\TradeInBundle\Application\Port\TradeInTransactions;
use Phil\TradeInBundle\Application\PurchaseRegister;
use Phil\TradeInBundle\Application\TradeInDesk;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\IdentityPolicy;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\ValueObject\CreditBonus;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTradeInRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInSchemaListener;
use Phil\TradeInBundle\Infrastructure\Memory\ImmediateTransactions;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryTradeInRepository;
use Phil\TradeInBundle\Infrastructure\StoredValue\StoreCreditPayout;
use Phil\TradeInBundle\PhilTradeInBundle;
use Phil\TradeInBundle\Tests\Fixture\RecordingStock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilTradeInBundle::class)]
final class PhilTradeInBundleTest extends TestCase
{
    public function testTheDoctrineStore(): void
    {
        $container = $this->load([]);
        $connection = new Reference('doctrine.dbal.default_connection');

        self::assertTrue($container->getParameter('phil_trade_in.enabled'));
        self::assertSame(DbalTradeInRepository::class, (string) $container->getAlias(TradeInRepository::class));
        self::assertTrue($container->getAlias(TradeInRepository::class)->isPublic());
        self::assertSame(DbalBuylistRepository::class, (string) $container->getAlias(BuylistRepository::class));
        self::assertTrue($container->getAlias(BuylistRepository::class)->isPublic());
        self::assertEquals([$connection], $container->getDefinition(DbalTradeInRepository::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(DbalBuylistRepository::class)->getArguments());
        self::assertEquals([$connection], $container->getDefinition(TradeInSchemaListener::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(TradeInSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([$connection], $container->getDefinition(DbalTransactions::class)->getArguments());
        self::assertSame(DbalTransactions::class, (string) $container->getAlias(TradeInTransactions::class));
        self::assertFalse($container->hasDefinition(InMemoryTradeInRepository::class));
        self::assertFalse($container->hasDefinition(InMemoryBuylistRepository::class));
        self::assertFalse($container->hasDefinition(ImmediateTransactions::class));
    }

    public function testTheServicesAndTheirDefaults(): void
    {
        $container = $this->load([]);

        self::assertEquals([
            new Reference(TradeInRepository::class),
            new Reference(BuylistRepository::class),
            new Reference(TradeInTransactions::class),
            new Reference(CreditPayout::class),
            new Reference('phil_trade_in.clock'),
            new Reference('phil_trade_in.credit_bonus'),
            14,
            IdentityPolicy::Cash,
            null,
        ], $container->getDefinition(TradeInDesk::class)->getArguments());
        self::assertTrue($container->getDefinition(TradeInDesk::class)->isPublic());
        self::assertEquals([new Reference(BuylistRepository::class), new Reference('phil_trade_in.credit_bonus')], $container->getDefinition(Buylist::class)->getArguments());
        self::assertTrue($container->getDefinition(Buylist::class)->isPublic());
        self::assertEquals([new Reference(TradeInRepository::class)], $container->getDefinition(PurchaseRegister::class)->getArguments());
        self::assertTrue($container->getDefinition(PurchaseRegister::class)->isPublic());
        self::assertEquals([new Reference(StoreCredits::class)], $container->getDefinition(StoreCreditPayout::class)->getArguments());
        self::assertSame(StoreCreditPayout::class, (string) $container->getAlias(CreditPayout::class));
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_trade_in.clock')->getFactory());
        self::assertSame([CreditBonus::class, 'ofPercent'], $container->getDefinition('phil_trade_in.credit_bonus')->getFactory());
        self::assertSame(['0'], $container->getDefinition('phil_trade_in.credit_bonus')->getArguments());
        self::assertFalse($container->hasAlias(TradedInStock::class));
    }

    public function testTheMemoryStoreAndTheOtherOptions(): void
    {
        $container = $this->load([[
            'store' => 'memory',
            'credit_bonus_percent' => '25',
            'quote_validity_days' => 7,
            'identity_required' => 'always',
            'stock' => RecordingStock::class,
        ]]);

        self::assertSame(InMemoryTradeInRepository::class, (string) $container->getAlias(TradeInRepository::class));
        self::assertTrue($container->getAlias(TradeInRepository::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryTradeInRepository::class)->getTag('kernel.reset'));
        self::assertSame(InMemoryBuylistRepository::class, (string) $container->getAlias(BuylistRepository::class));
        self::assertTrue($container->getAlias(BuylistRepository::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryBuylistRepository::class)->getTag('kernel.reset'));
        self::assertTrue($container->hasDefinition(ImmediateTransactions::class));
        self::assertSame(ImmediateTransactions::class, (string) $container->getAlias(TradeInTransactions::class));
        self::assertFalse($container->hasDefinition(DbalTradeInRepository::class));
        self::assertFalse($container->hasDefinition(DbalBuylistRepository::class));
        self::assertFalse($container->hasDefinition(TradeInSchemaListener::class));
        self::assertFalse($container->hasDefinition(DbalTransactions::class));
        self::assertSame(['25'], $container->getDefinition('phil_trade_in.credit_bonus')->getArguments());
        self::assertSame(RecordingStock::class, (string) $container->getAlias(TradedInStock::class));

        $desk = $container->getDefinition(TradeInDesk::class);
        self::assertSame(7, $desk->getArgument(6));
        self::assertSame(IdentityPolicy::Always, $desk->getArgument(7));
        self::assertEquals(new Reference(TradedInStock::class), $desk->getArgument(8));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['store' => 'doctrine', 'connection' => 'shop']]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalTradeInRepository::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(TradeInSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheLimitsOfTheOptions(): void
    {
        self::assertSame(0, $this->load([['quote_validity_days' => 0]])->getDefinition(TradeInDesk::class)->getArgument(6));
        self::assertSame(365, $this->load([['quote_validity_days' => 365]])->getDefinition(TradeInDesk::class)->getArgument(6));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedOptions(): iterable
    {
        yield 'a validity below zero' => [['quote_validity_days' => -1]];
        yield 'a validity above a year' => [['quote_validity_days' => 366]];
        yield 'an unknown identity policy' => [['identity_required' => 'never']];
        yield 'an unknown store' => [['store' => 'files']];
        yield 'no connection' => [['connection' => '']];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedOptions')]
    public function testARefusedOption(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testABonusTheBundleRefusesIsRefusedWhenTheContainerIsBuilt(): void
    {
        $this->expectException(InvalidTradeIn::class);

        $this->load([['credit_bonus_percent' => '101']]);
    }

    public function testTheBundleCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false, 'credit_bonus_percent' => '101']]);

        self::assertFalse($container->getParameter('phil_trade_in.enabled'));
        self::assertFalse($container->hasDefinition(TradeInDesk::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_trade_in', $this->extension()->getAlias());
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
        $extension = new PhilTradeInBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
