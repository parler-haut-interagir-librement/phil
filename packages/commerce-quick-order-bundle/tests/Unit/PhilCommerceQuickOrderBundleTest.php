<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit;

use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceCatalogBundle\Application\ReservedSales;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogAdmission;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\DependencyInjection\QuickOrderRateLimitPass;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\QuickOrderSchemaListener;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit\RateLimitThrottle;
use Phil\CommerceQuickOrderBundle\PhilCommerceQuickOrderBundle;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Phil\RateLimitBundle\PhilRateLimitBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCommerceQuickOrderBundle::class)]
final class PhilCommerceQuickOrderBundleTest extends TestCase
{
    public function testTheAlias(): void
    {
        self::assertSame('phil_commerce_quick_order', $this->extension()->getAlias());
    }

    public function testADisabledBundleRegistersNothing(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_commerce_quick_order.enabled'));
        self::assertFalse($container->hasDefinition(QuickOrder::class));
    }

    public function testTheDefaultsKeepTheListsThroughDoctrineAndLookCodesUpInTheCatalogue(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_commerce_quick_order.enabled'));
        self::assertSame(DbalShoppingLists::class, (string) $container->getAlias(ShoppingListRepository::class));
        self::assertTrue($container->getAlias(ShoppingListRepository::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalShoppingLists::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(QuickOrderSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(QuickOrderSchemaListener::class)->getArguments());
        self::assertSame(CatalogCodeLookup::class, (string) $container->getAlias(CodeLookup::class));
        self::assertTrue($container->getAlias(CodeLookup::class)->isPublic());
        self::assertEquals([new Reference(ProductRepository::class), new Reference(BuyerAdmission::class), new Reference(GtinIndex::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(CatalogCodeLookup::class)->getArguments());

        $quickOrder = $container->getDefinition(QuickOrder::class);
        self::assertTrue($quickOrder->isPublic());
        self::assertEquals(new Reference(CodeLookup::class), $quickOrder->getArgument(0));
        self::assertEquals(new Reference(OrderModifier::class), $quickOrder->getArgument(1));
        self::assertInstanceOf(TaggedIteratorArgument::class, $quickOrder->getArgument(2));
        self::assertSame('phil_commerce.sellable_resolver', $quickOrder->getArgument(2)->getTag());
        self::assertEquals(new Reference(SellableOffers::class), $quickOrder->getArgument(3));
        self::assertSame([500, 65_536], [$quickOrder->getArgument(4), $quickOrder->getArgument(5)]);
        self::assertEquals(new Reference(RateLimitThrottle::class), $quickOrder->getArgument(6));
        self::assertSame(['paste' => 'phil_commerce_quick_order.paste', 'scan' => 'phil_commerce_quick_order.scan'], $container->getDefinition(RateLimitThrottle::class)->getArgument(2));

        self::assertEquals(new Reference(BuyerAdmission::class), $quickOrder->getArgument(7));
        self::assertInstanceOf(TaggedIteratorArgument::class, $quickOrder->getArgument(8));
        self::assertSame('phil_commerce.smallest_quantity', $quickOrder->getArgument(8)->getTag());
        self::assertInstanceOf(TaggedIteratorArgument::class, $quickOrder->getArgument(9));
        self::assertSame('phil_commerce.allowed_quantities', $quickOrder->getArgument(9)->getTag());
        self::assertSame(CatalogAdmission::class, (string) $container->getAlias(BuyerAdmission::class));
        self::assertEquals([new Reference(ReservedSales::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)], $container->getDefinition(CatalogAdmission::class)->getArguments());

        $lists = $container->getDefinition(ShoppingLists::class);
        self::assertTrue($lists->isPublic());
        self::assertEquals(new Reference(ShoppingListRepository::class), $lists->getArgument(0));
        self::assertInstanceOf(TaggedIteratorArgument::class, $lists->getArgument(1));
        self::assertSame('phil_commerce.sellable_resolver', $lists->getArgument(1)->getTag());
        self::assertSame(100, $lists->getArgument(2));
        self::assertEquals(new Reference(BuyerAdmission::class), $lists->getArgument(3));
        self::assertSame(DbalShoppingLists::class, (string) $this->load([['store' => 'doctrine']])->getAlias(ShoppingListRepository::class));
    }

    public function testTheOptionsReachTheServices(): void
    {
        $container = $this->load([['connection' => 'shop', 'gtin_index' => 'app.gtins', 'max_lines' => 200, 'max_bytes' => 4_096, 'max_lists' => 20]]);

        self::assertEquals([new Reference('doctrine.dbal.shop_connection')], $container->getDefinition(DbalShoppingLists::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'shop']], $container->getDefinition(QuickOrderSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertEquals(new Reference('app.gtins'), $container->getDefinition(CatalogCodeLookup::class)->getArgument(2));
        $gtins = $container->getDefinition(CatalogCodeLookup::class)->getArgument(2);
        self::assertInstanceOf(Reference::class, $gtins);
        self::assertSame(ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $gtins->getInvalidBehavior());
        self::assertSame([200, 4_096], [$container->getDefinition(QuickOrder::class)->getArgument(4), $container->getDefinition(QuickOrder::class)->getArgument(5)]);
        self::assertSame(20, $container->getDefinition(ShoppingLists::class)->getArgument(2));
    }

    public function testTheMemoryStoreIsResetBetweenRequests(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryShoppingLists::class, (string) $container->getAlias(ShoppingListRepository::class));
        self::assertTrue($container->getAlias(ShoppingListRepository::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryShoppingLists::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalShoppingLists::class));
        self::assertFalse($container->hasDefinition(QuickOrderSchemaListener::class));
    }

    public function testAnApplicationLooksCodesUpItsOwnWay(): void
    {
        $container = $this->load([['code_lookup' => 'app.codes']]);

        self::assertSame('app.codes', (string) $container->getAlias(CodeLookup::class));
        self::assertTrue($container->getAlias(CodeLookup::class)->isPublic());
        self::assertFalse($container->hasDefinition(CatalogCodeLookup::class));
    }

    public function testPastesAndScansCountAgainstTheLimitersNamed(): void
    {
        $container = $this->load([['rate_limits' => ['paste' => 'quick_order_paste', 'scan' => null]]]);
        $throttle = $container->getDefinition(RateLimitThrottle::class);

        self::assertEquals([new Reference(RateLimitEnforcer::class), new Reference('request_stack'), ['paste' => 'quick_order_paste', 'scan' => null]], $throttle->getArguments());
        self::assertEquals(new Reference(RateLimitThrottle::class), $container->getDefinition(QuickOrder::class)->getArgument(6));
    }

    public function testWithoutLimitersNothingIsCounted(): void
    {
        $container = $this->load([['rate_limits' => ['paste' => null, 'scan' => null]]], []);

        self::assertNull($container->getDefinition(QuickOrder::class)->getArgument(6));
        self::assertFalse($container->hasDefinition(RateLimitThrottle::class));
    }

    public function testOneLimiterIsEnoughToCount(): void
    {
        $container = $this->load([['rate_limits' => ['paste' => null]]]);

        self::assertSame(['paste' => null, 'scan' => 'phil_commerce_quick_order.scan'], $container->getDefinition(RateLimitThrottle::class)->getArgument(2));
    }

    public function testALimitWithoutTheRateLimitBundleIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIs('phil_commerce_quick_order.rate_limits counts pastes and scans against the limiters of phil/rate-limit-bundle: register PhilRateLimitBundle too, or set rate_limits.paste and rate_limits.scan to null to count nothing.');

        $this->load([['rate_limits' => ['paste' => null]]], []);
    }

    public function testALimitOutsideAKernelIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->extension()->load([['rate_limits' => ['paste' => null]]], new ContainerBuilder());
    }

    public function testTheBundleDeclaresItsLimitersToTheRateLimitBundle(): void
    {
        $container = new ContainerBuilder();
        $rateLimit = new PhilRateLimitBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $rateLimit);
        $container->registerExtension($rateLimit);
        $container->loadFromExtension('phil_rate_limit', ['limiters' => ['phil_commerce_quick_order.scan' => ['limit' => 60]]]);

        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($container);

        self::assertInstanceOf(ConfigurationExtensionInterface::class, $rateLimit);
        $configuration = $rateLimit->getConfiguration([], $container);
        self::assertInstanceOf(ConfigurationInterface::class, $configuration);
        /** @var array{limiters: array<string, array{policy: string, limit: int, interval: string, key: string, amount: int}>} $config */
        $config = new Processor()->processConfiguration($configuration, $container->getExtensionConfig('phil_rate_limit'));
        $paste = $config['limiters']['phil_commerce_quick_order.paste'];
        $scan = $config['limiters']['phil_commerce_quick_order.scan'];

        self::assertSame(['sliding_window', 15_000, '1 minute', 'user_or_ip', 1], [$paste['policy'], $paste['limit'], $paste['interval'], $paste['key'], $paste['amount']]);
        self::assertSame(['sliding_window', 60, '1 minute', 'user_or_ip'], [$scan['policy'], $scan['limit'], $scan['interval'], $scan['key']]);
    }

    public function testWithoutTheRateLimitBundleNothingIsDeclared(): void
    {
        $container = new ContainerBuilder();
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('phil_rate_limit'));
    }

    public function testTheBundleChecksTheLimitersNamed(): void
    {
        $container = new ContainerBuilder();
        new PhilCommerceQuickOrderBundle()->build($container);

        self::assertCount(1, array_filter($container->getCompilerPassConfig()->getBeforeOptimizationPasses(), static fn (object $pass): bool => $pass instanceof QuickOrderRateLimitPass));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedConfigurations(): iterable
    {
        yield 'another store' => [['store' => 'redis']];
        yield 'an empty connection' => [['connection' => '']];
        yield 'no line' => [['max_lines' => 0]];
        yield 'more lines than a list' => [['max_lines' => 501]];
        yield 'under 1 KiB' => [['max_bytes' => 1_023]];
        yield 'over 1 MiB' => [['max_bytes' => 1_048_577]];
        yield 'no list' => [['max_lists' => 0]];
        yield 'past a thousand lists' => [['max_lists' => 1_001]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('refusedConfigurations')]
    public function testAConfigurationOutOfBoundsIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([$config]);
    }

    public function testTheBoundsAreAllowed(): void
    {
        $low = $this->load([['max_lines' => 1, 'max_bytes' => 1_024, 'max_lists' => 1]]);
        $high = $this->load([['max_lines' => 500, 'max_bytes' => 1_048_576, 'max_lists' => 1_000]]);

        self::assertSame(1, $low->getDefinition(ShoppingLists::class)->getArgument(2));
        self::assertSame(1_000, $high->getDefinition(ShoppingLists::class)->getArgument(2));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>      $bundles
     */
    private function load(array $configs, array $bundles = ['PhilRateLimitBundle' => PhilRateLimitBundle::class]): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCommerceQuickOrderBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
