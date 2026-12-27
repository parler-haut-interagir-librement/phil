<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle;

use LogicException;
use Override;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceCatalogBundle\Application\CommunityCopies;
use Phil\CommerceCatalogBundle\Application\CompositeCosts;
use Phil\CommerceCatalogBundle\Application\CompositeProducts;
use Phil\CommerceCatalogBundle\Application\Contract\CommunityCopyLedger;
use Phil\CommerceCatalogBundle\Application\Contract\ProductClassification;
use Phil\CommerceCatalogBundle\Application\Contract\ProductCosts;
use Phil\CommerceCatalogBundle\Application\Contract\ProductListing;
use Phil\CommerceCatalogBundle\Application\Contract\ProductTypes;
use Phil\CommerceCatalogBundle\Application\Contract\ShopperListing;
use Phil\CommerceCatalogBundle\Application\Contract\UnitCosts;
use Phil\CommerceCatalogBundle\Application\PriceBookPrices;
use Phil\CommerceCatalogBundle\Application\PriceRulePreview;
use Phil\CommerceCatalogBundle\Application\PriceRuleSellables;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductAvailability;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Application\ProductTexts;
use Phil\CommerceCatalogBundle\Application\ProductTypeChecks;
use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Application\ReservedSales;
use Phil\CommerceCatalogBundle\Application\Rules\RuledChoices;
use Phil\CommerceCatalogBundle\Application\Rules\SaleConditions;
use Phil\CommerceCatalogBundle\Application\StruckPrices;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceCatalogBundle\Infrastructure\CustomFields\CustomFieldsProductTypes;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DbalProductListing;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DoctrineCommunityCopyLedger;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DoctrinePriceBookRepository;
use Phil\CommerceCatalogBundle\Infrastructure\Doctrine\DoctrineProductRepository;
use Phil\CommerceCatalogBundle\Infrastructure\Http\ProductFeedController;
use Phil\CommerceCatalogBundle\Infrastructure\Logistics\LogisticsLineShipping;
use Phil\CommerceCatalogBundle\Infrastructure\Logistics\LogisticsUnitCosts;
use Phil\CommerceCatalogBundle\Infrastructure\ProductFeeds\FeedDefinition;
use Phil\CommerceCatalogBundle\Infrastructure\ProductFeeds\ProductFeeds;
use Phil\CommerceCatalogBundle\Infrastructure\ProductFeeds\PublishProductFeed;
use Phil\CommerceCatalogBundle\Infrastructure\ProductFeeds\PublishProductFeedCommand;
use Phil\CommerceCatalogBundle\Infrastructure\ProductFeeds\PublishProductFeedHandler;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\DbalGtinIndex;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\GtinIndexListener;
use Phil\CommerceCatalogBundle\Infrastructure\QuickOrder\RebuildGtinIndexCommand;
use Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawalListener;
use Phil\CommerceCatalogBundle\Infrastructure\Redirects\WithdrawnProductRedirects;
use Phil\CommerceCatalogBundle\Infrastructure\Taxonomy\TaxonomyProductClassification;
use Phil\CommerceLogisticsBundle\Application\Contract\InventoryValuation;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;
use Phil\CustomFields\Validator;
use Phil\CustomFieldsBundle\Application\Schemas;
use Phil\DoctrineBehaviours\Translations;
use Phil\LocaleDimensions\DeclaredLocales;
use Phil\LocaleDimensions\Exception\InvalidLocaleDimension;
use Phil\ProductFeeds\Contract\ProductSource;
use Phil\ProductFeeds\FeedChannel;
use Phil\ProductFeeds\FeedFormat;
use Phil\ProductFeeds\FeedPublisher;
use Phil\RedirectsBundle\Application\RedirectTableCache;
use Phil\TaxonomyBundle\Domain\Repository\TaxonomyRepository;
use Phil\Url\Url;
use Psr\Clock\ClockInterface;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The catalogue, a module of the core of commerce: products — physical, digital or services — with their attributes,
 * their families and variants, and the composite products made of them, sold through the core's `SellableResolver`
 * under the reference type `product`; price books per customer group, channel, period and quantity tier, through the
 * core's `UnitPriceResolver`; and the channels' selections, through its `SellableAvailability`. Product names are
 * translated with `phil/doctrine-behaviours`; products are filed in the categories and tags of
 * `phil/taxonomy-bundle` when it registers its taxonomy.
 *
 * Price rules sell a product at the price the buyer chose, under the reference type `pay_what_you_want` with the
 * core's amount option, and community copies, under `community_copy`, funded by paid orders through the core's
 * `OrderPurchased`.
 *
 * The cost of a product, a composite's the sum of its parts', is read through `ProductCosts`, from the costing of
 * `phil/commerce-logistics-bundle` when the application registers it.
 *
 * With `phil/commerce-quick-order-bundle` registered, the quick order finds the products by the GTIN or the ISBN of
 * their `quick_order.gtin_attributes`, through `DbalGtinIndex`.
 *
 * A product's sale may be reserved to an audience: `ProductAccess` answers what a shopper is offered, and
 * `ReservedSales` checks the cart through the core's `SellableStock`. With `phil/redirects-bundle` registered and
 * `redirects.product_path` given, `WithdrawnProductRedirects` sends the former page of a product withdrawn for good to
 * its successor, or answers `410 Gone`.
 *
 * With `phil/custom-fields-bundle` registered, the product types are the kits of its schema `product_types.schema`,
 * through `CustomFieldsProductTypes`, and `ProductTypeChecks` checks the attributes of a product against its type.
 *
 * The module plugs into `phil/commerce-bundle`, and refuses to load without it. With DoctrineBundle, products, their
 * translations, price books and community copies are mapped and stored. Promotions are the module `phil/commerce-promotions-bundle`.
 *
 * ```yaml
 * phil_commerce_catalog:
 *     pay_what_you_want: { default_maximum: 50000 }
 *     struck_prices: { minimum_days: 180, window_days: 365 }
 *     quick_order: { gtin_attributes: [gtin, isbn] }
 *     redirects: { product_path: '/products/{sku}' }
 *     product_types: { schema: product }
 *     translations:
 *         locales: { fr_CA: [fr], fr: [en], en: [] }
 * ```
 */
final class PhilCommerceCatalogBundle extends AbstractBundle
{
    /** The logistics module's tag, by its value: the catalogue names it without reading the module's bundle class. */
    private const string LINE_SHIPPING_TAG = 'phil_commerce_logistics.line_shipping';

    /** The `RuledChoices` of the payment methods, from `rules.payment_methods`. */
    public const string PAYMENT_CHOICES = 'phil_commerce_catalog.payment_choices';

    /** The `RuledChoices` of the delivery methods, from `rules.delivery_methods`. */
    public const string DELIVERY_CHOICES = 'phil_commerce_catalog.delivery_choices';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_catalog';

    /**
     * The products are filed in `phil/taxonomy-bundle` when it registers its taxonomy.
     */
    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if (!$container->hasDefinition(TaxonomyProductClassification::TAXONOMY) && !$container->hasAlias(TaxonomyProductClassification::TAXONOMY)) {
                    $container->removeDefinition(TaxonomyProductClassification::class);
                    $container->removeAlias(ProductClassification::class);
                }
            }
        });
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('translations')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('locales')
                            ->info('The locales the products are shown in, each with the locales tried after it: {fr_CA: [fr], fr: [en], en: []}. None: every product in its own name.')
                            ->useAttributeAsKey('locale')
                            ->normalizeKeys(false)
                            ->arrayPrototype()->scalarPrototype()->cannotBeEmpty()->end()->end()
                            ->defaultValue([])
                            ->validate()
                                ->always(static function (array $locales): array {
                                    try {
                                        DeclaredLocales::fromArray($locales);
                                    } catch (InvalidLocaleDimension $invalidLocaleDimension) {
                                        throw new InvalidConfigurationException('phil_commerce_catalog.translations.locales: '.$invalidLocaleDimension->getMessage(), 0, $invalidLocaleDimension);
                                    }

                                    return $locales;
                                })
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('pay_what_you_want')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('default_maximum')
                            ->info("The highest price a buyer may choose for a product without a maximum of its own, in minor units of the product's currency; none: such a product is not sold at a chosen price.")
                            ->min(1)
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('rules')
                    ->info('The conditions of phil/rules that offer a payment or delivery method, by its code: {payment_methods: {invoice: \'{"version": 1, "condition": {"type": "fact.equals", "operands": {"fact": "customer_group", "value": "wholesale"}}}\'}}; a method without one is always offered.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('payment_methods')->useAttributeAsKey('code')->normalizeKeys(false)->scalarPrototype()->cannotBeEmpty()->end()->end()
                        ->arrayNode('delivery_methods')->useAttributeAsKey('code')->normalizeKeys(false)->scalarPrototype()->cannotBeEmpty()->end()->end()
                    ->end()
                ->end()
                ->arrayNode('struck_prices')
                    ->info('When a page strikes a price through: only a price the shop actually charged, long enough and recently enough; by default six months within the last twelve, the time test of the Competition Bureau.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('minimum_days')->info('How long the shop charged the reference price, at least, within the window.')->min(1)->defaultValue(StruckPrices::DEFAULT_MINIMUM_DAYS)->end()
                        ->integerNode('window_days')->info('How many days before the price shown the minimum days are counted in; as many as minimum_days at least.')->min(1)->defaultValue(StruckPrices::DEFAULT_WINDOW_DAYS)->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $days): bool => $days['window_days'] < $days['minimum_days'])
                        ->thenInvalid('phil_commerce_catalog.struck_prices: window_days is shorter than minimum_days, so no price is ever struck through.')
                    ->end()
                ->end()
                ->arrayNode('product_feeds')
                    ->info('The product feeds, by name, each written to a file by phil/product-feeds: {google: {path: "%kernel.project_dir%/public/feeds/google.xml", title: "The Dice Shop", link: "https://shop.example/", description: "Dice and games.", product_link: "https://shop.example/products/{sku}"}}.')
                    ->useAttributeAsKey('name')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('path')->info('Where the file is served from, in an existing, writable directory.')->isRequired()->cannotBeEmpty()->end()
                            ->enumNode('format')->values(['xml', 'tsv'])->defaultValue('xml')->end()
                            ->scalarNode('title')->info("The store's name, written in the RSS channel.")->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('link')->info("The store's address.")->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('description')->info('A sentence that describes the store.')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('channel')->info('The channel whose selection is published; none publishes what every channel sells, and prices without a channel.')->defaultNull()->end()
                            ->scalarNode('locale')->info("The locale of the names, along the chain of translations.locales; none publishes each product's own name.")->defaultNull()->end()
                            ->scalarNode('product_link')->info("The address of a product's page: {sku}, {family}.")->isRequired()->cannotBeEmpty()
                                ->validate()
                                    ->ifTrue(static fn (mixed $link): bool => !\is_string($link) || (!str_contains($link, '{sku}') && !str_contains($link, '{family}')))
                                    ->thenInvalid('The product link %s names {sku} or {family}.')
                                ->end()
                            ->end()
                            ->scalarNode('image_link')->info('The address of a product\'s image: {sku}, {family}; an "image" attribute holding an address wins.')->defaultNull()->end()
                            ->arrayNode('attributes')
                                ->info('The attribute, or variant axis, each field reads when not its own name: {color: colour, gtin: ean}.')
                                ->useAttributeAsKey('field')
                                ->normalizeKeys(false)
                                ->scalarPrototype()->cannotBeEmpty()->end()
                                ->validate()
                                    ->ifTrue(static fn (array $attributes): bool => [] !== array_diff(array_keys($attributes), FeedDefinition::FIELDS))
                                    ->thenInvalid('The fields a feed reads are '.implode(', ', FeedDefinition::FIELDS).'; %s names another.')
                                ->end()
                            ->end()
                            ->booleanNode('allow_localhost')->info('Whether the addresses may be on localhost, in development and tests.')->defaultFalse()->end()
                            ->integerNode('max_age')->info('How long a cache keeps the file the route of config/routes.php serves, in seconds.')->min(0)->defaultValue(FeedDefinition::DEFAULT_MAX_AGE)->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('redirects')
                    ->info('The redirects of the products withdrawn for good, through phil/redirects-bundle: list the service Phil\\CommerceCatalogBundle\\Infrastructure\\Redirects\\WithdrawnProductRedirects in phil_redirects.providers.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('product_path')
                            ->info("The path of a product's page, {sku} standing for its SKU: /products/{sku}. None: no redirect.")
                            ->defaultNull()
                            ->validate()
                                ->ifTrue(static fn (mixed $path): bool => null !== $path && (!\is_string($path) || !str_starts_with($path, '/') || !str_contains($path, '{sku}')))
                                ->thenInvalid('The path of a product\'s page %s starts with "/" and names {sku}.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('product_types')
                    ->info('The product types of phil/custom-fields-bundle, when the application registers it: each type a kit of this schema.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('schema')->info('The schema whose kits are the product types.')->cannotBeEmpty()->defaultValue(CustomFieldsProductTypes::DEFAULT_SCHEMA)->end()
                    ->end()
                ->end()
                ->arrayNode('quick_order')
                    ->info('The GTIN index of phil/commerce-quick-order-bundle, when the application registers it.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('gtin_attributes')
                            ->info('The attributes of a product that hold its GTIN, UPC, EAN or ISBN; run phil:commerce-catalog:rebuild-gtin-index after changing them.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                            ->requiresAtLeastOneElement()
                            // DbalGtinIndex::DEFAULT_ATTRIBUTE, written out: reading the constant would load a class
                            // whose interface comes from phil/commerce-quick-order-bundle, which may not be installed.
                            ->defaultValue(['gtin'])
                        ->end()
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
            throw new LogicException('PhilCommerceCatalogBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');
        }

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommerceCatalogBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\CommerceCatalogBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{translations: array{locales: array<string, list<string>>}, pay_what_you_want: array{default_maximum: ?int}, struck_prices: array{minimum_days: int, window_days: int}, rules: array{payment_methods: array<string, string>, delivery_methods: array<string, string>}, product_feeds: array<string, array{path: string, format: string, title: string, link: string, description: string, channel: ?string, locale: ?string, product_link: string, image_link: ?string, attributes: array<string, string>, allow_localhost: bool, max_age: int}>, quick_order: array{gtin_attributes: list<string>}, redirects: array{product_path: ?string}, product_types: array{schema: string}} $config */
        $services = $container->services();
        $services->set(StruckPrices::class)->args([$config['struck_prices']['minimum_days'], $config['struck_prices']['window_days']])->public();

        // Every service reads a repository: Doctrine's, below. An application storing the module's data otherwise
        // declares the services itself, with its own adapters.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $locales = $config['translations']['locales'];

        if ([] === $locales) {
            $services->set(ProductTexts::class)->public();
        } else {
            $services->set('phil_commerce_catalog.translations', Translations::class)->args([new Reference('doctrine.orm.entity_manager')]);
            $services->set('phil_commerce_catalog.locales', DeclaredLocales::class)->factory([DeclaredLocales::class, 'fromArray'])->args([$locales]);
            $services->set(ProductTexts::class)
                ->args([new Reference('phil_commerce_catalog.translations'), new Reference('phil_commerce_catalog.locales'), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
                ->public();
        }

        // Tagged by the core's autoconfiguration: sellable resolvers of the types `product`, `pay_what_you_want` and
        // `community_copy`, the options of `pay_what_you_want`, a unit price resolver, the channels' selections.
        $services->set(ProductSellables::class)->args([new Reference(ProductRepository::class), new Reference(ProductTexts::class)])->autoconfigure();
        // The price rules: a price the buyer chose, a community copy.
        $services->set(PriceRuleSellables::class)
            ->args([new Reference(ProductRepository::class), new Reference(ProductTexts::class), new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE), $config['pay_what_you_want']['default_maximum']])
            ->autoconfigure();
        // Funded by each order the core says was paid in full.
        $services->set(CommunityCopies::class)
            ->args([new Reference(ProductRepository::class), new Reference(CommunityCopyLedger::class), new Reference(OrderRepository::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->tag('kernel.event_listener', ['event' => OrderPurchased::class, 'method' => '__invoke'])
            ->public();
        $services->set(SaleConditions::class)->public();
        $services->set(PriceBookPrices::class)->autowire()->autoconfigure()->tag('kernel.reset', ['method' => 'reset']);
        $services->set(PriceRulePreview::class)->autowire()->public();
        $services->set(self::PAYMENT_CHOICES, RuledChoices::class)->args([new Reference(SaleConditions::class), $config['rules']['payment_methods']])->public();
        $services->set(self::DELIVERY_CHOICES, RuledChoices::class)->args([new Reference(SaleConditions::class), $config['rules']['delivery_methods']])->public();
        $services->set(ProductAvailability::class)->autowire()->autoconfigure();
        $services->set(ProductAccess::class)->autowire()->public();
        // Tagged as a `SellableStock` by the core's autoconfiguration: the cart's review checks the reserved sales.
        $services->set(ReservedSales::class)->autowire()->autoconfigure();
        $services->set(ProductVariants::class)->autowire()->public();
        $services->set(CompositeProducts::class)->autowire()->public();
        // The cost of a product, a composite's the sum of its parts': from the logistics module's costing when the
        // application registers it, or from the application's own `UnitCosts`; unknown without either.
        $services->set(CompositeCosts::class)->args([new Reference(ProductRepository::class), new Reference(UnitCosts::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]);
        $services->alias(ProductCosts::class, CompositeCosts::class)->public();

        if ($this->hasBundle($builder, 'PhilCommerceLogisticsBundle')) {
            $services->set(LogisticsUnitCosts::class)->args([new Reference(InventoryValuation::class)]);
            $services->alias(UnitCosts::class, LogisticsUnitCosts::class);
            // A digital product or a service never ships: the logistics module neither ships nor counts its lines.
            $services->set(LogisticsLineShipping::class)->args([new Reference(ProductRepository::class)])->tag(self::LINE_SHIPPING_TAG);
        }

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        // The ports by reflection: the bundle class wires adapters, and names no class of the domain.
        foreach ([DoctrineProductRepository::class, DoctrinePriceBookRepository::class, DoctrineCommunityCopyLedger::class] as $adapter) {
            $services->set($adapter)->args([new Reference('doctrine.orm.entity_manager')]);

            foreach (new ReflectionClass($adapter)->getInterfaceNames() as $port) {
                $services->alias($port, $adapter)->public();
            }
        }

        $services->set(DbalProductListing::class)
            ->args([new Reference('doctrine.dbal.default_connection'), [] === $locales ? null : new Reference('phil_commerce_catalog.locales')])
            ->public();
        $services->alias(ProductListing::class, DbalProductListing::class)->public();
        $services->alias(ShopperListing::class, DbalProductListing::class)->public();

        // The quick order finds products by the GTINs of their attributes, kept in step by the listener as the ORM
        // writes the products.
        if ($this->hasBundle($builder, 'PhilCommerceQuickOrderBundle')) {
            $connection = new Reference('doctrine.dbal.default_connection');
            $services->set(DbalGtinIndex::class)->args([$connection, array_values(array_unique($config['quick_order']['gtin_attributes']))]);
            $services->alias(GtinIndex::class, DbalGtinIndex::class)->public();
            $services->set(GtinIndexListener::class)
                ->args([new Reference(DbalGtinIndex::class), $connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => 'default'])
                ->tag('doctrine.event_listener', ['event' => 'postPersist', 'connection' => 'default'])
                ->tag('doctrine.event_listener', ['event' => 'postUpdate', 'connection' => 'default'])
                ->tag('doctrine.event_listener', ['event' => 'postRemove', 'connection' => 'default']);

            if (class_exists(Command::class)) {
                $services->set(RebuildGtinIndexCommand::class)->args([new Reference(DbalGtinIndex::class)])->tag('console.command');
            }
        }

        // The product types are the kits of a schema of custom fields.
        if ($this->hasBundle($builder, 'PhilCustomFieldsBundle')) {
            $services->set(CustomFieldsProductTypes::class)->args([new Reference(Schemas::class), new Reference(Validator::class), $config['product_types']['schema']]);
            $services->alias(ProductTypes::class, CustomFieldsProductTypes::class)->public();
            $services->set(ProductTypeChecks::class)->autowire()->public();
        }

        $this->loadProductFeeds($config['product_feeds'], $container);

        $productPath = $config['redirects']['product_path'];

        if (null !== $productPath) {
            if (!$this->hasBundle($builder, 'PhilRedirectsBundle')) {
                throw new LogicException('phil_commerce_catalog.redirects sends the pages of withdrawn products through phil/redirects-bundle: register PhilRedirectsBundle.');
            }

            $services->set(WithdrawnProductRedirects::class)->args([new Reference('doctrine.dbal.default_connection'), $productPath])->public();
            $services->set(WithdrawalListener::class)
                ->args([new Reference(RedirectTableCache::class)])
                ->tag('doctrine.event_listener', ['event' => 'postPersist', 'connection' => 'default'])
                ->tag('doctrine.event_listener', ['event' => 'postUpdate', 'connection' => 'default'])
                ->tag('doctrine.event_listener', ['event' => 'postRemove', 'connection' => 'default']);
        }

        if (class_exists(TaxonomyProductClassification::TAXONOMY)) {
            $services->set(TaxonomyProductClassification::class)->args([new Reference(TaxonomyProductClassification::TAXONOMY), new Reference(TaxonomyRepository::class)]);
            $services->alias(ProductClassification::class, TaxonomyProductClassification::class)->public();
        }
    }

    /**
     * The feeds of phil/product-feeds, when it is installed: one definition per feed, the service that publishes them,
     * the command, the handler of Symfony Messenger when it is installed too, and the controller of the route that
     * serves the files.
     *
     * @param array<string, array{path: string, format: string, title: string, link: string, description: string, channel: ?string, locale: ?string, product_link: string, image_link: ?string, attributes: array<string, string>, allow_localhost: bool, max_age: int}> $feeds
     */
    private function loadProductFeeds(array $feeds, ContainerConfigurator $container): void
    {
        if (!interface_exists(ProductSource::class)) {
            if ([] !== $feeds) {
                throw new LogicException('phil_commerce_catalog.product_feeds publishes the catalogue through phil/product-feeds: require it.');
            }

            return;
        }

        $services = $container->services();
        $definitions = [];

        foreach ($feeds as $name => $feed) {
            // The factories are named by strings: a closure cannot be dumped into the compiled container.
            $definitions[] = new Definition(FeedDefinition::class, [
                $name,
                $feed['path'],
                new Definition(FeedFormat::class, [$feed['format']])->setFactory(FeedFormat::class.'::from'),
                new Definition(FeedChannel::class, [
                    $feed['title'],
                    new Definition(Url::class, [$feed['link'], $feed['allow_localhost']])->setFactory(Url::class.'::fromString'),
                    $feed['description'],
                ]),
                $feed['product_link'],
                $feed['image_link'],
                $feed['channel'],
                $feed['locale'],
                $feed['attributes'],
                $feed['allow_localhost'],
                $feed['max_age'],
            ]);
        }

        $services->set(FeedPublisher::class);
        $services->set(ProductFeeds::class)
            ->args([
                $definitions,
                new Reference(ProductListing::class),
                new Reference(ClockInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                new Reference(FeedPublisher::class),
                new Reference(PriceBookPrices::class),
                new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            ])
            ->public();
        $services->set(PublishProductFeedHandler::class)->args([new Reference(ProductFeeds::class)]);

        if (interface_exists(MessageBusInterface::class)) {
            $services->get(PublishProductFeedHandler::class)->tag('messenger.message_handler', ['handles' => PublishProductFeed::class]);
        }

        if (class_exists(Command::class)) {
            $services->set(PublishProductFeedCommand::class)->args([new Reference(ProductFeeds::class)])->tag('console.command');
        }

        if (class_exists(BinaryFileResponse::class)) {
            $services->set(ProductFeedController::class)->args([new Reference(ProductFeeds::class)])->tag('controller.service_arguments')->public();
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
