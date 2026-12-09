<?php

declare(strict_types=1);

namespace Phil\CouponsBundle;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Coupons;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Infrastructure\Console\GenerateCommand;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponSchemaListener;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponStore;
use Phil\CouponsBundle\Infrastructure\Http\CouponLinkListener;
use Phil\CouponsBundle\Infrastructure\Http\PendingCoupon;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Promo codes for what is sold outside the catalogue — donations, tickets, memberships —, kept apart from the
 * catalogue's promotions: offers and the codes that give them, batches, links that open the shop with a code applied,
 * uses counted once an order is placed, and the coupon for the next order.
 *
 * ```yaml
 * phil_coupons:
 *     link_parameter: coupon
 *     next_order:
 *         offer: thank-you
 *         valid_days: 90
 * ```
 *
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, link_parameter: string|null, next_order: array{offer: string|null, valid_days: positive-int, prefix: string, length: int}}
 */
final class PhilCouponsBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_coupons';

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
                    ->info('Where the offers, codes and uses are kept: "doctrine", or "memory" for tests.')
                    ->values(['doctrine', 'memory'])
                    ->defaultValue('doctrine')
                ->end()
                ->scalarNode('connection')
                    ->info('The Doctrine DBAL connection of the tables.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('link_parameter')
                    ->info('The query parameter of a link that opens the shop with a code applied; null reads no link.')
                    ->defaultValue('coupon')
                ->end()
                ->arrayNode('next_order')
                    ->info('The coupon issued for the next order once an order is confirmed.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('offer')
                            ->info('The offer it gives; null issues none.')
                            ->defaultNull()
                        ->end()
                        ->integerNode('valid_days')
                            ->info('How many days it stays open.')
                            ->min(1)
                            ->defaultValue(90)
                        ->end()
                        ->scalarNode('prefix')
                            ->info('Letters and digits put before its code.')
                            ->defaultValue('')
                        ->end()
                        ->integerNode('length')
                            ->info('How many random characters follow the prefix.')
                            ->min(4)
                            ->max(32)
                            ->defaultValue(10)
                        ->end()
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
        $builder->setParameter('phil_coupons.enabled', $config['enabled']);

        if (!$config['enabled']) {
            return;
        }

        $services = $container->services();

        if ('memory' === $config['store']) {
            $services->set(InMemoryCouponStore::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(CouponStore::class, InMemoryCouponStore::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalCouponStore::class)->args([$connection]);
            $services->alias(CouponStore::class, DbalCouponStore::class)->public();
            $services->set(CouponSchemaListener::class)
                ->args([$connection])
                ->tag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        }

        $store = new Reference(CouponStore::class);
        $clock = new Reference(ClockInterface::class);
        $services->set(Coupons::class)->args([$store, $clock])->public();
        $services->set(Batches::class)->args([$store, $clock])->public();
        $services->set('phil_coupons.next_order_format', CodeFormat::class)
            ->args([$config['next_order']['prefix'], $config['next_order']['length']]);
        $services->set(NextOrderCoupons::class)
            ->args([$store, new Reference(Batches::class), $clock, $config['next_order']['offer'], $config['next_order']['valid_days'], new Reference('phil_coupons.next_order_format')])
            ->public();
        $services->set(PendingCoupon::class)->args([new Reference('request_stack')])->public();
        $services->set(GenerateCommand::class)
            ->args([new Reference(Batches::class)])
            ->tag('console.command', ['command' => 'phil:coupons:generate', 'description' => 'Generates a batch of promo codes for an offer']);

        if (null !== $config['link_parameter']) {
            $services->set(CouponLinkListener::class)
                ->args([new Reference(PendingCoupon::class), $config['link_parameter']])
                ->tag('kernel.event_listener', ['event' => KernelEvents::REQUEST]);
        }
    }
}
