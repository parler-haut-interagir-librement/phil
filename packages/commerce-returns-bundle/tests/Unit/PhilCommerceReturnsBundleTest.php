<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use LogicException;
use Phil\CommerceCatalogBundle\PhilCommerceCatalogBundle;
use Phil\CommerceLogisticsBundle\PhilCommerceLogisticsBundle;
use Phil\CommercePromotionsBundle\PhilCommercePromotionsBundle;
use Phil\CommerceReturnsBundle\Application\Contract\GuestContacts;
use Phil\CommerceReturnsBundle\Application\Contract\RecentPrices;
use Phil\CommerceReturnsBundle\Application\Contract\ReturnLabels;
use Phil\CommerceReturnsBundle\Application\Contract\ReturnSlipRenderer;
use Phil\CommerceReturnsBundle\Application\Contract\SetParts;
use Phil\CommerceReturnsBundle\Application\Contract\ShipmentDates;
use Phil\CommerceReturnsBundle\Application\Contract\SpecialDiscounts;
use Phil\CommerceReturnsBundle\Application\GuestReturnLinks;
use Phil\CommerceReturnsBundle\Application\GuestReturns;
use Phil\CommerceReturnsBundle\Application\Port\Restocking;
use Phil\CommerceReturnsBundle\Application\Port\StoreCreditGranter;
use Phil\CommerceReturnsBundle\Application\ReturnCreditNotes;
use Phil\CommerceReturnsBundle\Application\ReturnDocumentTypes;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Application\ReturnsGateway;
use Phil\CommerceReturnsBundle\Application\ReturnSlips;
use Phil\CommerceReturnsBundle\Application\ShopReasons;
use Phil\CommerceReturnsBundle\Domain\Contract\CustomerReturns;
use Phil\CommerceReturnsBundle\Domain\Repository\ReturnRepository;
use Phil\CommerceReturnsBundle\Domain\Rma\DeliveryRefund;
use Phil\CommerceReturnsBundle\Domain\Rma\ReceiptlessMode;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReceiptlessPolicy;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnPolicy;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ShopReason;
use Phil\CommerceReturnsBundle\Infrastructure\Catalog\CatalogSetParts;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineCustomerReturns;
use Phil\CommerceReturnsBundle\Infrastructure\Doctrine\DoctrineReturnRepository;
use Phil\CommerceReturnsBundle\Infrastructure\Logistics\LogisticsRestocking;
use Phil\CommerceReturnsBundle\Infrastructure\Logistics\LogisticsShipmentDates;
use Phil\CommerceReturnsBundle\Infrastructure\PagedMedia\PagedMediaReturnSlips;
use Phil\CommerceReturnsBundle\Infrastructure\Privacy\ReturnsPrivacy;
use Phil\CommerceReturnsBundle\Infrastructure\Promotions\PromotionSpecials;
use Phil\CommerceReturnsBundle\Infrastructure\StoredValue\StoredValueStoreCredit;
use Phil\CommerceReturnsBundle\PhilCommerceReturnsBundle;
use Phil\CommerceStoredValueBundle\PhilCommerceStoredValueBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(PhilCommerceReturnsBundle::class)]
final class PhilCommerceReturnsBundleTest extends TestCase
{
    public function testItWiresReturns(): void
    {
        $container = $this->load([]);

        self::assertSame('phil_commerce_returns', $this->extension()->getAlias());
        $returns = $container->getDefinition(Returns::class);
        self::assertTrue($returns->isPublic());
        self::assertTrue($returns->isAutowired());
        self::assertSame([30, false, 0, DeliveryRefund::ShopsFault, null], $container->getDefinition('phil_commerce_returns.policy')->getArguments());
        self::assertSame([ReturnPolicy::class, 'of'], $container->getDefinition('phil_commerce_returns.policy')->getFactory());
        self::assertSame('phil_commerce_returns.policy', $this->referenced($returns->getArgument('$policy')));
        self::assertNull($returns->getArgument('$limiter'));

        foreach (['$labels' => ReturnLabels::class, '$dispatcher' => 'event_dispatcher'] as $argument => $id) {
            $reference = $returns->getArgument($argument);
            self::assertInstanceOf(Reference::class, $reference);
            self::assertSame([$id, ContainerInterface::NULL_ON_INVALID_REFERENCE], [(string) $reference, $reference->getInvalidBehavior()]);
        }

        $notes = $container->getDefinition(ReturnCreditNotes::class);
        self::assertTrue($notes->isPublic());
        self::assertTrue($notes->isAutowired());
        self::assertSame('event_dispatcher', $this->referenced($notes->getArgument('$dispatcher')));
        self::assertTrue($container->getDefinition(ReturnSlips::class)->isPublic());
        self::assertSame(PagedMediaReturnSlips::class, (string) $container->getAlias(ReturnSlipRenderer::class));
        self::assertSame('translator', $this->referenced($container->getDefinition(PagedMediaReturnSlips::class)->getArgument(0)));
        self::assertSame(['RS-', 8], $container->getDefinition(ReturnDocumentTypes::class)->getArguments());
        self::assertTrue($container->getDefinition(ReturnDocumentTypes::class)->isAutoconfigured());

        foreach ([CatalogSetParts::class, PromotionSpecials::class, LogisticsShipmentDates::class] as $adapter) {
            self::assertFalse($container->hasDefinition($adapter));
        }

        $restocking = $returns->getArgument('$restocking');
        self::assertInstanceOf(TaggedIteratorArgument::class, $restocking);
        self::assertSame('phil_commerce_returns.restocking', $restocking->getTag());
        self::assertSame([[]], $container->getDefinition(ReturnsGateway::class)->getTag('phil_commerce.payment_gateway'));
        self::assertFalse($container->hasDefinition(StoredValueStoreCredit::class));
        self::assertArrayNotHasKey('$storeCredit', $returns->getArguments());
        self::assertSame(ShopReasons::class, $this->referenced($returns->getArgument('$reasons')));
        self::assertSame([[], true], $container->getDefinition(ShopReasons::class)->getArguments());
        self::assertTrue($container->getDefinition(ShopReasons::class)->isPublic());
        self::assertSame('phil_commerce_returns.receiptless', $this->referenced($returns->getArgument('$receiptless')));
        self::assertSame([ReceiptlessPolicy::class, 'of'], $container->getDefinition('phil_commerce_returns.receiptless')->getFactory());
        self::assertSame([ReceiptlessMode::Refused, 30, 30, 1, null], $container->getDefinition('phil_commerce_returns.receiptless')->getArguments());
        self::assertNull($returns->getArgument('$prices'));
    }

    public function testTheShopsReasonsAreListed(): void
    {
        $container = $this->load(['shop_reasons' => ['required_from_staff' => false, 'reasons' => ['scratched_disc' => 'damaged', '42' => 'other']]]);

        [$reasons, $required] = $container->getDefinition(ShopReasons::class)->getArguments();
        self::assertFalse($required);
        self::assertIsArray($reasons);
        self::assertContainsOnlyInstancesOf(Definition::class, $reasons);
        $listed = [];

        foreach ($reasons as $reason) {
            self::assertSame([[ShopReason::class, 'of'], ShopReason::class], [$reason->getFactory(), $reason->getClass()]);
            $listed[] = [$reason->getArgument(0), $reason->getArgument(1)];
        }

        self::assertSame([['scratched_disc', ReturnReason::Damaged], ['42', ReturnReason::Other]], $listed);
    }

    public function testReturnsWithoutAReceiptAreValuedAtTheApplicationsPrices(): void
    {
        $container = $this->load(['receiptless' => ['mode' => 'credit_or_exchange', 'price_days' => 1, 'period_days' => 1, 'max_returns' => null, 'max_value' => 1]]);
        $returns = $container->getDefinition(Returns::class);

        self::assertSame([ReceiptlessMode::CreditOrExchange, 1, 1, null, 1], $container->getDefinition('phil_commerce_returns.receiptless')->getArguments());
        $prices = $returns->getArgument('$prices');
        self::assertInstanceOf(Reference::class, $prices);
        self::assertSame([RecentPrices::class, ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE], [(string) $prices, $prices->getInvalidBehavior()]);
        self::assertSame(ReceiptlessMode::Refund, $this->load(['receiptless' => ['mode' => 'refund']])->getDefinition('phil_commerce_returns.receiptless')->getArgument(0));
        self::assertSame(1, $this->load(['receiptless' => ['max_returns' => 1]])->getDefinition('phil_commerce_returns.receiptless')->getArgument(3));
    }

    public function testTheConfiguration(): void
    {
        $container = $this->load(['window_days' => 0, 'window_from' => 'shipped', 'restocking_fee' => 1_000_000, 'delivery_refund' => 'whole_order', 'expiry_days' => 1, 'rate_limiter' => 'limiter.returns', 'slips' => ['prefix' => 'RET-', 'digits' => 18]]);

        self::assertSame([0, true, 1_000_000, DeliveryRefund::WholeOrder, 1], $container->getDefinition('phil_commerce_returns.policy')->getArguments());
        self::assertSame('limiter.returns', $this->referenced($container->getDefinition(Returns::class)->getArgument('$limiter')));
        self::assertSame(['RET-', 18], $container->getDefinition(ReturnDocumentTypes::class)->getArguments());
        self::assertSame(DeliveryRefund::Never, $this->load(['delivery_refund' => 'never'])->getDefinition('phil_commerce_returns.policy')->getArgument(3));
    }

    public function testTheLowestValuesAreAccepted(): void
    {
        $container = $this->load(['window_days' => 0, 'window_from' => 'placed', 'restocking_fee' => 0, 'expiry_days' => 1, 'slips' => ['digits' => 1]]);

        self::assertSame([0, false, 0, DeliveryRefund::ShopsFault, 1], $container->getDefinition('phil_commerce_returns.policy')->getArguments());
        self::assertSame(['RS-', 1], $container->getDefinition(ReturnDocumentTypes::class)->getArguments());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badConfigurations(): iterable
    {
        yield 'a negative window' => [['window_days' => -1]];
        yield 'a negative fee' => [['restocking_fee' => -1]];
        yield 'more than everything' => [['restocking_fee' => 1_000_001]];
        yield 'an unknown start of the window' => [['window_from' => 'delivered']];
        yield 'an unknown delivery refund' => [['delivery_refund' => 'sometimes']];
        yield 'an expiry of no day' => [['expiry_days' => 0]];
        yield 'no digit' => [['slips' => ['digits' => 0]]];
        yield 'too many digits' => [['slips' => ['digits' => 19]]];
        yield 'guest returns without a secret' => [['guest_returns' => ['enabled' => true]]];
        yield 'guest returns with an empty secret' => [['guest_returns' => ['secret' => '']]];
        yield 'a link of no minute' => [['guest_returns' => ['secret' => str_repeat('s', 32), 'link_minutes' => 0]]];
        yield 'a reason of the shop in capitals' => [['shop_reasons' => ['reasons' => ['Scratched' => 'damaged']]]];
        yield 'a reason of the shop with a hyphen' => [['shop_reasons' => ['reasons' => ['scratched-disc' => 'damaged']]]];
        yield 'a reason of the shop with a line feed' => [['shop_reasons' => ['reasons' => ["scratched\n" => 'damaged']]]];
        yield 'a reason of the shop under no reason' => [['shop_reasons' => ['reasons' => ['scratched' => 'scratched']]]];
        yield 'an unknown mode without a receipt' => [['receiptless' => ['mode' => 'always']]];
        yield 'prices of no day' => [['receiptless' => ['price_days' => 0]]];
        yield 'a period of no day' => [['receiptless' => ['period_days' => 0]]];
        yield 'no return without a receipt' => [['receiptless' => ['max_returns' => 0]]];
        yield 'a value of nothing' => [['receiptless' => ['max_value' => 0]]];
        yield 'returns counted as text' => [['receiptless' => ['max_returns' => '2']]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('badConfigurations')]
    public function testABadConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load($config);
    }

    public function testGuestReturnsAreOffByDefault(): void
    {
        $container = $this->load([]);

        self::assertFalse($container->hasDefinition(GuestReturns::class));
        self::assertFalse($container->hasDefinition(GuestReturnLinks::class));
    }

    public function testGuestReturnsSignTheirLinksWithTheSecret(): void
    {
        $secret = str_repeat('s', 32);
        $container = $this->load(['guest_returns' => ['secret' => $secret]]);

        self::assertSame([$secret], $container->getDefinition(GuestReturnLinks::class)->getArguments());
        $guest = $container->getDefinition(GuestReturns::class);
        self::assertTrue($guest->isPublic());
        self::assertTrue($guest->isAutowired());
        $contacts = $guest->getArgument('$contacts');
        self::assertInstanceOf(Reference::class, $contacts);
        self::assertSame([GuestContacts::class, ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE], [(string) $contacts, $contacts->getInvalidBehavior()]);
        self::assertSame(1_440, $guest->getArgument('$linkMinutes'));
        self::assertNull($guest->getArgument('$limiter'));

        $container = $this->load(['guest_returns' => ['secret' => $secret, 'link_minutes' => 1, 'rate_limiter' => 'limiter.guest_returns']]);
        self::assertSame(1, $container->getDefinition(GuestReturns::class)->getArgument('$linkMinutes'));
        self::assertSame('limiter.guest_returns', $this->referenced($container->getDefinition(GuestReturns::class)->getArgument('$limiter')));
    }

    public function testWithTheStoredValueModuleStoreCreditIsWired(): void
    {
        $container = $this->load([], ['DoctrineBundle' => DoctrineBundle::class, 'PhilCommerceStoredValueBundle' => PhilCommerceStoredValueBundle::class]);

        self::assertTrue($container->getDefinition(StoredValueStoreCredit::class)->isAutowired());
        self::assertSame(StoredValueStoreCredit::class, (string) $container->getAlias(StoreCreditGranter::class));
        $argument = $container->getDefinition(Returns::class)->getArgument('$storeCredit');
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame(StoreCreditGranter::class, (string) $argument);
    }

    public function testTheModulesThatKnowSetsSpecialsAndShipmentsPlugTheirAdapters(): void
    {
        $container = $this->load([], ['DoctrineBundle' => DoctrineBundle::class, 'PhilCommerceCatalogBundle' => PhilCommerceCatalogBundle::class, 'PhilCommercePromotionsBundle' => PhilCommercePromotionsBundle::class, 'PhilCommerceLogisticsBundle' => PhilCommerceLogisticsBundle::class]);
        $returns = $container->getDefinition(Returns::class);

        foreach (['$sets' => [CatalogSetParts::class, SetParts::class], '$specials' => [PromotionSpecials::class, SpecialDiscounts::class], '$shipments' => [LogisticsShipmentDates::class, ShipmentDates::class]] as $argument => [$adapter, $port]) {
            self::assertTrue($container->getDefinition($adapter)->isAutowired());
            self::assertSame($adapter, (string) $container->getAlias($port));
            self::assertSame($port, $this->referenced($returns->getArgument($argument)));
        }
    }

    public function testTheLogisticsRestockingIsOffByDefault(): void
    {
        self::assertFalse($this->load([], ['DoctrineBundle' => DoctrineBundle::class, 'PhilCommerceLogisticsBundle' => PhilCommerceLogisticsBundle::class])->hasDefinition(LogisticsRestocking::class));
        self::assertFalse($this->load(['logistics_restocking' => ['enabled' => false, 'location' => 'returns']])->hasDefinition(LogisticsRestocking::class));
    }

    public function testTheLogisticsRestockingPutsUnitsBackWhereTheyLeftOrInOnePlace(): void
    {
        $bundles = ['DoctrineBundle' => DoctrineBundle::class, 'PhilCommerceLogisticsBundle' => PhilCommerceLogisticsBundle::class];
        $restocking = $this->load(['logistics_restocking' => true], $bundles)->getDefinition(LogisticsRestocking::class);

        self::assertTrue($restocking->isAutowired());
        self::assertSame([[]], $restocking->getTag('phil_commerce_returns.restocking'));
        self::assertNull($restocking->getArgument('$location'));
        self::assertSame('returns', $this->load(['logistics_restocking' => ['location' => 'returns']], $bundles)->getDefinition(LogisticsRestocking::class)->getArgument('$location'));
        self::assertSame(str_repeat('a', 64), $this->load(['logistics_restocking' => ['location' => str_repeat('a', 64)]], $bundles)->getDefinition(LogisticsRestocking::class)->getArgument('$location'));
        // Sixty-four characters of two bytes each: the pattern counts characters, not bytes.
        self::assertSame(str_repeat('é', 64), $this->load(['logistics_restocking' => ['location' => str_repeat('é', 64)]], $bundles)->getDefinition(LogisticsRestocking::class)->getArgument('$location'));
        self::assertSame('a', $this->load(['logistics_restocking' => ['location' => 'a']], $bundles)->getDefinition(LogisticsRestocking::class)->getArgument('$location'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badLocations(): iterable
    {
        yield 'empty' => [''];
        yield 'a space first' => [' returns'];
        yield 'a space last' => ['returns '];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'a line' => ["returns\n"];
        yield 'a number' => [12];
    }

    #[DataProvider('badLocations')]
    public function testTheLocationOfTheReturnsIsTheCodeOfALocation(mixed $location): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The location of the returns is the code of a location: 1 to 64 characters, neither starting nor ending with a space.');

        $this->load(['logistics_restocking' => ['location' => $location]], ['DoctrineBundle' => DoctrineBundle::class, 'PhilCommerceLogisticsBundle' => PhilCommerceLogisticsBundle::class]);
    }

    public function testTheLogisticsRestockingNeedsTheLogistics(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('phil_commerce_returns.logistics_restocking puts units back in the stock of phil/commerce-logistics-bundle: register PhilCommerceLogisticsBundle too.');

        $this->load(['logistics_restocking' => true]);
    }

    public function testWithoutARendererNoSlipIsPrinted(): void
    {
        $container = $this->load([]);
        $container->removeAlias(ReturnSlipRenderer::class);
        new PhilCommerceReturnsBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if (str_starts_with($pass::class, 'Symfony\\Component\\DependencyInjection\\Compiler\\CompilerPassInterface@anonymous')) {
                $pass->process($container);
            }
        }

        self::assertFalse($container->hasDefinition(ReturnSlips::class));

        $kept = $this->load([]);
        new PhilCommerceReturnsBundle()->build($kept);

        foreach ($kept->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if (str_starts_with($pass::class, 'Symfony\\Component\\DependencyInjection\\Compiler\\CompilerPassInterface@anonymous')) {
                $pass->process($kept);
            }
        }

        self::assertTrue($kept->hasDefinition(ReturnSlips::class));
    }

    public function testARendererDefinedByTheApplicationKeepsTheSlips(): void
    {
        $container = $this->load([]);
        $container->removeAlias(ReturnSlipRenderer::class);
        $container->setDefinition(ReturnSlipRenderer::class, new Definition(PagedMediaReturnSlips::class));
        new PhilCommerceReturnsBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if (str_starts_with($pass::class, 'Symfony\\Component\\DependencyInjection\\Compiler\\CompilerPassInterface@anonymous')) {
                $pass->process($container);
            }
        }

        self::assertTrue($container->hasDefinition(ReturnSlips::class));
    }

    public function testRestockingIsTaggedByAutoconfiguration(): void
    {
        self::assertSame(['phil_commerce_returns.restocking' => [[]]], $this->load([], [])->getAutoconfiguredInstanceof()[Restocking::class]->getTags());
    }

    public function testWithDoctrineEverythingIsStored(): void
    {
        $container = $this->load([]);

        self::assertSame(DoctrineReturnRepository::class, (string) $container->getAlias(ReturnRepository::class));
        self::assertTrue($container->getAlias(ReturnRepository::class)->isPublic());
        $argument = $container->getDefinition(DoctrineReturnRepository::class)->getArgument(0);
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame('doctrine.orm.entity_manager', (string) $argument);
        self::assertSame(DoctrineCustomerReturns::class, (string) $container->getAlias(CustomerReturns::class));
        self::assertTrue($container->getDefinition(ReturnsPrivacy::class)->isAutowired());
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $container->getDefinition(ReturnsPrivacy::class)->getTags());
    }

    public function testWithDoctrineTheMappingIsPrepended(): void
    {
        $container = $this->withCore();
        $container->setParameter('kernel.bundles', ['DoctrineBundle' => DoctrineBundle::class]);
        $container->registerExtension($this->extensionNamed('doctrine'));

        $this->prepending()->prepend($container);

        self::assertSame([['orm' => ['mappings' => ['PhilCommerceReturnsBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => \dirname((string) new ReflectionClass(PhilCommerceReturnsBundle::class)->getFileName()).'/Domain/Model',
            'prefix' => 'Phil\CommerceReturnsBundle\Domain\Model',
        ]]]]], $container->getExtensionConfig('doctrine'));
    }

    public function testWithoutDoctrineNothingIsRegistered(): void
    {
        $container = $this->load([], ['PhilCommerceStoredValueBundle' => PhilCommerceStoredValueBundle::class]);

        foreach ([Returns::class, ReturnsGateway::class, StoredValueStoreCredit::class, DoctrineReturnRepository::class, ReturnsPrivacy::class] as $service) {
            self::assertFalse($container->hasDefinition($service), $service);
        }
    }

    public function testWithoutDoctrineNothingIsPrepended(): void
    {
        $container = $this->withCore();
        $container->registerExtension($this->extensionNamed('doctrine'));

        $this->prepending()->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    public function testItRefusesToPrependWithoutTheCore(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('PhilCommerceReturnsBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');

        $this->prepending()->prepend(new ContainerBuilder());
    }

    public function testTheMappingIsAdaptedToMySqlAsTheOrmLoadsIt(): void
    {
        self::assertSame([['event' => 'loadClassMetadata']], $this->load([])->getDefinition(BinaryKeysListener::class)->getTag('doctrine.event_listener'));
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $bundles
     */
    private function load(array $config, array $bundles = ['DoctrineBundle' => DoctrineBundle::class]): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', $bundles);
        $this->extension()->load([$config], $container);

        return $container;
    }

    private function withCore(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extensionNamed('phil_commerce'));

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilCommerceReturnsBundle()->getContainerExtension();
        self::assertNotNull($extension);

        return $extension;
    }

    private function prepending(): PrependExtensionInterface
    {
        $extension = $this->extension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);

        return $extension;
    }

    private function extensionNamed(string $alias): Extension
    {
        return new class($alias) extends Extension {
            public function __construct(private readonly string $alias)
            {
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return $this->alias;
            }
        };
    }

    private function referenced(mixed $argument): string
    {
        self::assertInstanceOf(Reference::class, $argument);

        return (string) $argument;
    }
}
