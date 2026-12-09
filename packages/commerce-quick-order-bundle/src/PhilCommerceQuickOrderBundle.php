<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle;

use Override;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\SellableOffers;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceQuickOrderBundle\Application\Port\CodeLookup;
use Phil\CommerceQuickOrderBundle\Application\Port\GtinIndex;
use Phil\CommerceQuickOrderBundle\Application\QuickOrder;
use Phil\CommerceQuickOrderBundle\Application\ShoppingLists;
use Phil\CommerceQuickOrderBundle\Domain\Contract\ShoppingListRepository;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\DependencyInjection\QuickOrderRateLimitPass;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\DbalShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\Doctrine\QuickOrderSchemaListener;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryShoppingLists;
use Phil\CommerceQuickOrderBundle\Infrastructure\RateLimit\RateLimitThrottle;
use Phil\RateLimitBundle\Application\RateLimitEnforcer;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Quick ordering for the commerce core: `QuickOrder` fills a cart from a paste, a scan, a shopping list or a past order,
 * with a preview first; `ShoppingLists` keeps the named lists. Codes are looked up in the catalogue, and GTINs through
 * the `GtinIndex` service — the catalogue's `DbalGtinIndex` — or the application's own when it names one. Pastes and
 * scans count against limiters of `phil/rate-limit-bundle` when `rate_limits` names them.
 *
 * ```yaml
 * phil_commerce_quick_order:
 *     max_lines: 200
 *     rate_limits: { paste: quick_order_paste, scan: quick_order_scan }
 * ```
 *
 * @phpstan-type Config array{
 *     enabled: bool,
 *     store: string,
 *     connection: string,
 *     code_lookup: ?string,
 *     gtin_index: ?string,
 *     max_lines: int,
 *     max_bytes: int,
 *     max_lists: int,
 *     rate_limits: array{paste: ?string, scan: ?string},
 * }
 */
final class PhilCommerceQuickOrderBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_commerce_quick_order';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new QuickOrderRateLimitPass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->enumNode('store')
                    ->info('Where the shopping lists are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the table.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('code_lookup')
                    ->info("The service that looks a code up, in place of the catalogue's products.")
                    ->defaultNull()
                ->end()
                ->scalarNode('gtin_index')
                    ->info('The service implementing GtinIndex, through which the catalogue lookup finds GTINs and ISBNs; by default the GtinIndex service, which phil/commerce-catalog-bundle declares.')
                    ->defaultNull()
                ->end()
                ->integerNode('max_lines')
                    ->info('The most lines one paste holds.')
                    ->min(1)->max(QuickOrder::MAX_LINES)
                    ->defaultValue(QuickOrder::MAX_LINES)
                ->end()
                ->integerNode('max_bytes')
                    ->info('The longest paste, in bytes.')
                    ->min(1_024)->max(1_048_576)
                    ->defaultValue(QuickOrder::MAX_BYTES)
                ->end()
                ->integerNode('max_lists')
                    ->info('The most shopping lists one owner keeps.')
                    ->min(1)->max(1_000)
                    ->defaultValue(ShoppingLists::MAX_LISTS)
                ->end()
                ->arrayNode('rate_limits')
                    ->info('The limiters of phil/rate-limit-bundle the buyers count against, per request; none counts nothing.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('paste')->info('The limiter of a paste, previewed or applied.')->defaultNull()->end()
                        ->scalarNode('scan')->info('The limiter of a scan.')->defaultNull()->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        $builder->setParameter('phil_commerce_quick_order.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryShoppingLists::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(ShoppingListRepository::class, InMemoryShoppingLists::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalShoppingLists::class)->args([$connection]);
            $services->alias(ShoppingListRepository::class, DbalShoppingLists::class)->public();
            $services->set(QuickOrderSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        if (null === $config['code_lookup']) {
            $services->set(CatalogCodeLookup::class)
                ->args([new Reference(ProductRepository::class), new Reference($config['gtin_index'] ?? GtinIndex::class, null === $config['gtin_index'] ? ContainerInterface::NULL_ON_INVALID_REFERENCE : ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE)]);
            $services->alias(CodeLookup::class, CatalogCodeLookup::class)->public();
        } else {
            $services->alias(CodeLookup::class, $config['code_lookup'])->public();
        }

        $throttle = null;

        if (null !== $config['rate_limits']['paste'] || null !== $config['rate_limits']['scan']) {
            if (!$this->hasBundle($builder, 'PhilRateLimitBundle')) {
                throw new InvalidConfigurationException('phil_commerce_quick_order.rate_limits counts against the limiters of phil/rate-limit-bundle: register PhilRateLimitBundle too.');
            }

            $services->set(RateLimitThrottle::class)->args([new Reference(RateLimitEnforcer::class), new Reference('request_stack'), $config['rate_limits']]);
            $throttle = new Reference(RateLimitThrottle::class);
        }

        $services->set(QuickOrder::class)
            ->args([
                new Reference(CodeLookup::class),
                new Reference(OrderModifier::class),
                new TaggedIteratorArgument(PhilCommerceBundle::SELLABLE_RESOLVER_TAG),
                new Reference(SellableOffers::class),
                $config['max_lines'],
                $config['max_bytes'],
                $throttle,
            ])
            ->public();
        $services->set(ShoppingLists::class)
            ->args([new Reference(ShoppingListRepository::class), new TaggedIteratorArgument(PhilCommerceBundle::SELLABLE_RESOLVER_TAG), $config['max_lists']])
            ->public();
    }

    private function hasBundle(ContainerBuilder $builder, string $bundle): bool
    {
        // Through the bag rather than `getParameter()`, which static analysis types from the container of
        // whatever application analyses the bundle, not from the kernel that loads it.
        $bundles = $builder->getParameterBag()->all()['kernel.bundles'] ?? null;

        return \is_array($bundles) && isset($bundles[$bundle]);
    }
}
