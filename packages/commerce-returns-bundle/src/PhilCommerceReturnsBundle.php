<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle;

use LogicException;
use Override;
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
use Phil\PagedMedia\Pdf\Document;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\InlineServiceConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * Returns, a module of the core of commerce: return requests — RMAs — authorized, sent back for information,
 * received and inspected or expired, the resellable units put back on the shelf, and the value refunded, given as
 * store credit or used for an exchange; their credit notes, their slips and their labels.
 *
 * The module plugs into `phil/commerce-bundle`, and refuses to load without it. Its services read its storage and
 * the core's orders and payments, Doctrine's all: they are registered with DoctrineBundle only. Each optional
 * module plugs an adapter in when the application registers it: store credit on `phil/commerce-stored-value-bundle`,
 * sets on `phil/commerce-catalog-bundle`, specials on `phil/commerce-promotions-bundle`, shipment dates on
 * `phil/commerce-logistics-bundle`, whose stock also takes the resellable units back when `logistics_restocking` is
 * enabled; slips are drawn with `phil/paged-media` when it is installed. Returns asked without an account open with
 * `guest_returns`, the application implementing `GuestContacts`. The shop keeps its own reasons of return in
 * `shop_reasons`; goods come back without a receipt only when `receiptless` says so, the application implementing
 * `RecentPrices`.
 *
 * ```yaml
 * phil_commerce_returns:
 *     window_days: 30
 *     window_from: shipped
 *     restocking_fee: 150000
 *     delivery_refund: shops_fault
 *     expiry_days: 30
 *     rate_limiter: limiter.returns
 *     logistics_restocking: { location: returns }
 *     slips: { prefix: 'RS-', digits: 8 }
 *     guest_returns: { secret: '%env(RETURN_LINK_SECRET)%', link_minutes: 1440, rate_limiter: limiter.guest_returns }
 *     shop_reasons: { required_from_staff: true, reasons: { scratched_disc: damaged, missing_parts: defective } }
 *     receiptless: { mode: credit_or_exchange, price_days: 30, period_days: 30, max_returns: 1, max_value: 10000 }
 * ```
 */
final class PhilCommerceReturnsBundle extends AbstractBundle
{
    /** The tags phil/privacy-bundle gathers its exporters and erasers by. */
    public const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    public const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_returns';

    /**
     * Return slips are drawn when a renderer is there: `phil/paged-media`'s, or the application's own.
     */
    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if ($container->hasDefinition(ReturnSlips::class) && !$container->hasDefinition(ReturnSlipRenderer::class) && !$container->hasAlias(ReturnSlipRenderer::class)) {
                    $container->removeDefinition(ReturnSlips::class);
                }
            }
        });
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('window_days')
                    ->info('How many days after an order is placed — or last shipped — its goods may come back.')
                    ->defaultValue(30)
                    ->min(0)
                ->end()
                ->enumNode('window_from')
                    ->info("What the window counts from: the order's placement, or its last shipment when the logistics module knows one.")
                    ->values(['placed', 'shipped'])
                    ->defaultValue('placed')
                ->end()
                ->integerNode('restocking_fee')
                    ->info('The share kept on the lines the shop is not at fault for, in parts per million: 150000 for 15 %.')
                    ->defaultValue(0)
                    ->min(0)
                    ->max(1_000_000)
                ->end()
                ->enumNode('delivery_refund')
                    ->info('When the delivery charge is given back, once per order: never, with a return the shop is at fault for or the one bringing back every unit, or only with the latter.')
                    ->values(array_map(static fn (DeliveryRefund $policy): string => $policy->value, DeliveryRefund::cases()))
                    ->defaultValue(DeliveryRefund::ShopsFault->value)
                ->end()
                ->integerNode('expiry_days')
                    ->info('How many days an authorized return waits for its goods before Returns::expire() expires it; null for ever.')
                    ->defaultNull()
                    ->min(1)
                ->end()
                ->scalarNode('rate_limiter')
                    ->info('The service of a rate limiter factory of symfony/rate-limiter that bounds the returns each customer asks for; null for none.')
                    ->defaultNull()
                ->end()
                ->arrayNode('logistics_restocking')
                    ->info('Puts the resellable units of a received return back in the stock of phil/commerce-logistics-bundle, at the cost they left at when its costing is on.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('location')
                            ->info('The code of the location every return goes to, a returns area; null for the one each SKU left from.')
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $location): bool => !\is_string($location) || 1 !== preg_match('/^\S(?:.{0,62}\S)?$/Du', $location))
                                ->thenInvalid('The location of the returns is the code of a location: 1 to 64 characters, neither starting nor ending with a space.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('slips')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('prefix')->info('Printed before the number of each return slip.')->defaultValue('RS-')->end()
                        ->integerNode('digits')->info('The digits each slip number is padded to.')->defaultValue(8)->min(1)->max(18)->end()
                    ->end()
                ->end()
                ->arrayNode('guest_returns')
                    ->info('Returns asked without an account: the order number and the email address open a signed link; the application implements GuestContacts.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('secret')
                            ->info('The secret the links are signed with, 32 bytes or more; an environment variable, say.')
                            ->isRequired()
                            ->cannotBeEmpty()
                        ->end()
                        ->integerNode('link_minutes')->info("How long a link opens the order's returns.")->defaultValue(1_440)->min(1)->end()
                        ->scalarNode('rate_limiter')
                            ->info('The service of a rate limiter factory of symfony/rate-limiter that bounds the links asked for each order; null for none.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('shop_reasons')
                    ->info("The shop's own reasons of return, each under one of the module's; their labels are the translations of phil_commerce_returns.shop_reason.<code>.")
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('required_from_staff')
                            ->info('Whether a return the staff asks for names one of them for each line; an integration or a customer may still give the reason alone.')
                            ->defaultTrue()
                        ->end()
                        ->arrayNode('reasons')
                            ->info("By code, the module's reason each falls under, which says whether the shop is at fault: {scratched_disc: damaged}.")
                            ->useAttributeAsKey('code')
                            ->normalizeKeys(false)
                            ->enumPrototype()->values(array_map(static fn (ReturnReason $reason): string => $reason->value, ReturnReason::cases()))->end()
                            ->validate()
                                ->ifTrue(static fn (array $reasons): bool => [] !== array_filter(array_keys($reasons), static fn (int|string $code): bool => 1 !== preg_match('/^[a-z0-9_]{1,32}$/D', (string) $code)))
                                ->thenInvalid('The code of a reason of the shop is 1 to 32 lowercase letters, digits and underscores.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('receiptless')
                    ->info('Returns without a receipt (LS-11): refused by default; the application implements RecentPrices otherwise.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->enumNode('mode')
                            ->info('refused; credit_or_exchange, settled as store credit or an exchange only; or refund, paid out by the till as well.')
                            ->values(array_map(static fn (ReceiptlessMode $mode): string => $mode->value, ReceiptlessMode::cases()))
                            ->defaultValue(ReceiptlessMode::Refused->value)
                        ->end()
                        ->integerNode('price_days')->info('How many days back the lowest price of a unit is looked for.')->defaultValue(30)->min(1)->end()
                        ->integerNode('period_days')->info("How many days back a customer's returns without a receipt are counted.")->defaultValue(30)->min(1)->end()
                        // A scalar node: an integer node takes null only when null is its default, and one return is.
                        ->scalarNode('max_returns')
                            ->info('How many a customer may ask for over the period; null for no bound.')
                            ->defaultValue(1)
                            ->validate()
                                ->ifTrue(static fn (mixed $max): bool => null !== $max && (!\is_int($max) || $max < 1))
                                ->thenInvalid('A customer may ask for one return without a receipt or more over the period, or null for no bound.')
                            ->end()
                        ->end()
                        ->integerNode('max_value')->info('What they may come to over the period, in minor units; null for no bound.')->defaultNull()->min(1)->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The check runs while extensions prepend, the one moment the container knows every registered extension;
     * each extension then loads in a container of its own.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('phil_commerce')) {
            throw new LogicException('PhilCommerceReturnsBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');
        }

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommerceReturnsBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\CommerceReturnsBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(Restocking::class)->addTag('phil_commerce_returns.restocking');

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        /** @var array{window_days: int, window_from: string, restocking_fee: int, delivery_refund: string, expiry_days: ?int, rate_limiter: ?string, logistics_restocking: array{enabled: bool, location: ?string}, slips: array{prefix: string, digits: int}, guest_returns: array{enabled: bool, secret?: string, link_minutes: int, rate_limiter: ?string}, shop_reasons: array{required_from_staff: bool, reasons: array<int|string, string>}, receiptless: array{mode: string, price_days: int, period_days: int, max_returns: ?int, max_value: ?int}} $config */
        $services = $container->services();
        $services->set(ReturnsGateway::class)->tag('phil_commerce.payment_gateway');
        $services->set(ReturnDocumentTypes::class)->args([$config['slips']['prefix'], $config['slips']['digits']])->autoconfigure();
        $services->set('phil_commerce_returns.policy', ReturnPolicy::class)
            ->factory([ReturnPolicy::class, 'of'])
            ->args([$config['window_days'], 'shipped' === $config['window_from'], $config['restocking_fee'], DeliveryRefund::from($config['delivery_refund']), $config['expiry_days']]);
        $services->set(ShopReasons::class)->public()->args([
            array_map(
                // A numeric code comes back from the keys as an integer.
                static fn (int|string $code, string $category): InlineServiceConfigurator => inline_service(ShopReason::class)->factory([ShopReason::class, 'of'])->args([(string) $code, ReturnReason::from($category)]),
                array_keys($config['shop_reasons']['reasons']),
                $config['shop_reasons']['reasons'],
            ),
            $config['shop_reasons']['required_from_staff'],
        ]);
        $receiptless = $config['receiptless'];
        $services->set('phil_commerce_returns.receiptless', ReceiptlessPolicy::class)
            ->factory([ReceiptlessPolicy::class, 'of'])
            ->args([ReceiptlessMode::from($receiptless['mode']), $receiptless['price_days'], $receiptless['period_days'], $receiptless['max_returns'], $receiptless['max_value']]);
        $returns = $services->set(Returns::class)->autowire()->public()
            ->arg('$policy', service('phil_commerce_returns.policy'))
            ->arg('$restocking', tagged_iterator('phil_commerce_returns.restocking'))
            ->arg('$labels', service(ReturnLabels::class)->nullOnInvalid())
            ->arg('$limiter', null === $config['rate_limiter'] ? null : service($config['rate_limiter']))
            ->arg('$dispatcher', service('event_dispatcher')->nullOnInvalid())
            ->arg('$reasons', service(ShopReasons::class))
            ->arg('$receiptless', service('phil_commerce_returns.receiptless'))
            // Returns without a receipt are valued at the application's prices: none is taken without them.
            ->arg('$prices', ReceiptlessMode::Refused->value === $receiptless['mode'] ? null : service(RecentPrices::class));
        $services->set(ReturnCreditNotes::class)->autowire()->public()
            ->arg('$dispatcher', service('event_dispatcher')->nullOnInvalid());
        $services->set(ReturnSlips::class)->autowire()->public();

        // Returns asked without an account, when the application asks for them and tells the addresses.
        if ($config['guest_returns']['enabled']) {
            $guest = $config['guest_returns'];
            $services->set(GuestReturnLinks::class)->args([$guest['secret'] ?? '']);
            $services->set(GuestReturns::class)->autowire()->public()
                ->arg('$contacts', service(GuestContacts::class))
                ->arg('$linkMinutes', $guest['link_minutes'])
                ->arg('$limiter', null === $guest['rate_limiter'] ? null : service($guest['rate_limiter']));
        }

        if (class_exists(Document::class)) {
            $services->set(PagedMediaReturnSlips::class)->args([service('translator')->nullOnInvalid()]);
            $services->alias(ReturnSlipRenderer::class, PagedMediaReturnSlips::class);
        }

        // Store credit through the stored-value module, when the application registers it.
        if ($this->hasBundle($builder, 'PhilCommerceStoredValueBundle')) {
            $services->set(StoredValueStoreCredit::class)->autowire();
            $services->alias(StoreCreditGranter::class, StoredValueStoreCredit::class);
            $returns->arg('$storeCredit', service(StoreCreditGranter::class));
        }

        // Sets, specials and shipment dates through the modules that know them, when the application registers them.
        foreach (['PhilCommerceCatalogBundle' => [CatalogSetParts::class, SetParts::class, '$sets'], 'PhilCommercePromotionsBundle' => [PromotionSpecials::class, SpecialDiscounts::class, '$specials'], 'PhilCommerceLogisticsBundle' => [LogisticsShipmentDates::class, ShipmentDates::class, '$shipments']] as $bundle => [$adapter, $port, $argument]) {
            if ($this->hasBundle($builder, $bundle)) {
                $services->set($adapter)->autowire();
                $services->alias($port, $adapter);
                $returns->arg($argument, service($port));
            }
        }

        // The resellable units back in the logistics module's stock, when the application asks for it.
        if ($config['logistics_restocking']['enabled']) {
            if (!$this->hasBundle($builder, 'PhilCommerceLogisticsBundle')) {
                throw new LogicException('phil_commerce_returns.logistics_restocking puts units back in the stock of phil/commerce-logistics-bundle: register PhilCommerceLogisticsBundle too.');
            }

            $services->set(LogisticsRestocking::class)->autowire()
                ->arg('$location', $config['logistics_restocking']['location'])
                ->tag('phil_commerce_returns.restocking');
        }

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        if (interface_exists(PersonalDataEraser::class)) {
            $services->set(ReturnsPrivacy::class)->autowire()
                ->tag(self::PRIVACY_EXPORTER_TAG)
                ->tag(self::PRIVACY_ERASER_TAG);
        }

        // The ports by reflection: the bundle class wires adapters, and names no class of the domain.
        foreach ([DoctrineReturnRepository::class, DoctrineCustomerReturns::class] as $adapter) {
            $services->set($adapter)->args([service('doctrine.orm.entity_manager')]);

            foreach (new ReflectionClass($adapter)->getInterfaceNames() as $port) {
                $services->alias($port, $adapter)->public();
            }
        }
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
