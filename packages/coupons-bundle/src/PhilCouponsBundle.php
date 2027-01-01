<?php

declare(strict_types=1);

namespace Phil\CouponsBundle;

use Override;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Coupons;
use Phil\CouponsBundle\Application\Distributions;
use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Application\NextOrderCoupons;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Contract\CouponDeliveries;
use Phil\CouponsBundle\Domain\Contract\CouponStore;
use Phil\CouponsBundle\Infrastructure\Commerce\NextOrderOnPurchase;
use Phil\CouponsBundle\Infrastructure\Console\GenerateCommand;
use Phil\CouponsBundle\Infrastructure\Console\ImportCommand;
use Phil\CouponsBundle\Infrastructure\Console\SendCommand;
use Phil\CouponsBundle\Infrastructure\Doctrine\CouponSchemaListener;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Doctrine\DbalCouponStore;
use Phil\CouponsBundle\Infrastructure\Http\CouponLinkListener;
use Phil\CouponsBundle\Infrastructure\Http\PendingCoupon;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Infrastructure\Notifications\CouponSubjects;
use Phil\CouponsBundle\Infrastructure\Notifications\NotificationsCouponSender;
use Phil\NotificationsBundle\Application\Notifications;
use Psr\Clock\ClockInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Promo codes for what is sold outside the catalogue — donations, tickets, memberships —, kept apart from the
 * catalogue's promotions: offers and the codes that give them, batches, imports, links that open the shop with a code
 * applied, uses counted once an order is placed, codes sent to a list, and the coupon for the next order, issued at
 * each order phil/commerce-bundle says is paid.
 *
 * ```yaml
 * phil_coupons:
 *     link_parameter: coupon
 *     next_order:
 *         offer: thank-you
 *         valid_days: 90
 *     notifications:
 *         route: app_shop
 * ```
 *
 * @phpstan-type Config array{enabled: bool, store: string, connection: string, link_parameter: string|null, sender: string|null, next_order: array{offer: string|null, valid_days: positive-int, prefix: string, length: int, send: bool}, notifications: array{enabled: bool, route: string|null}}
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
                ->scalarNode('sender')
                    ->info("The CouponSender service that sends a code to its recipient, in place of the notifications'.")
                    ->defaultNull()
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
                        ->booleanNode('send')
                            ->info('Whether the coupon issued at a purchase of phil/commerce-bundle is sent to its customer.')
                            ->defaultTrue()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('notifications')
                    ->info('The codes sent as notifications, with phil/notifications-bundle registered.')
                    ->addDefaultsIfNotSet()
                    ->canBeDisabled()
                    ->children()
                        ->scalarNode('route')
                            ->info('The route of the page a notified code links to, with the code applied; null links nowhere.')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('phil_notifications')) {
            // A code is worth having at once: never left to a digest.
            $container->extension('phil_notifications', ['types' => [NotificationsCouponSender::TYPE => [
                'channels' => ['site', 'email'],
                'digest' => false,
            ]]]);
        }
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
            $services->set(InMemoryCouponDeliveries::class)->tag('kernel.reset', ['method' => 'reset']);
            $services->alias(CouponDeliveries::class, InMemoryCouponDeliveries::class)->public();
        } else {
            $connection = new Reference(\sprintf('doctrine.dbal.%s_connection', $config['connection']));
            $services->set(DbalCouponStore::class)->args([$connection]);
            $services->alias(CouponStore::class, DbalCouponStore::class)->public();
            $services->set(DbalCouponDeliveries::class)->args([$connection, new Reference(ClockInterface::class)]);
            $services->alias(CouponDeliveries::class, DbalCouponDeliveries::class)->public();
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

        $services->set(Imports::class)->args([$store, $clock])->public();
        $services->set(ImportCommand::class)
            ->args([new Reference(Imports::class)])
            ->tag('console.command', ['command' => 'phil:coupons:import', 'description' => 'Imports promo codes for an offer from a CSV file']);

        $sender = $this->sender($services, $builder, $config);

        if ($sender instanceof Reference) {
            $services->set(Distributions::class)->args([$store, new Reference(Batches::class), $sender, new Reference(CouponDeliveries::class)])->public();
            $services->set(SendCommand::class)
                ->args([new Reference(Distributions::class)])
                ->tag('console.command', ['command' => 'phil:coupons:send', 'description' => 'Sends a promo code to each person of a list']);
        }

        if (null !== $config['next_order']['offer'] && class_exists(OrderPurchased::class)) {
            $services->set(NextOrderOnPurchase::class)
                ->args([
                    new Reference(NextOrderCoupons::class),
                    $config['next_order']['send'] ? $sender : null,
                    new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    new Reference(CouponDeliveries::class),
                ])
                ->tag('kernel.event_listener', ['event' => OrderPurchased::class]);
        }
    }

    /**
     * What sends a code to its recipient: the application's sender when named, else the notifications when
     * phil/notifications-bundle is registered; none otherwise.
     *
     * @param Config $config
     */
    private function sender(ServicesConfigurator $services, ContainerBuilder $builder, array $config): ?Reference
    {
        if (null !== $config['sender']) {
            return new Reference($config['sender']);
        }

        $bundles = $builder->hasParameter('kernel.bundles') ? (array) $builder->getParameter('kernel.bundles') : [];

        if (!$config['notifications']['enabled'] || !class_exists(Notifications::class) || !\array_key_exists('PhilNotificationsBundle', $bundles)) {
            return null;
        }

        $services->set(NotificationsCouponSender::class)->args([new Reference(Notifications::class)]);
        $services->set(CouponSubjects::class)
            ->args([
                new Reference(CouponStore::class),
                new Reference('router', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                $config['notifications']['route'],
                $config['link_parameter'],
            ])
            ->autoconfigure();

        return new Reference(NotificationsCouponSender::class);
    }
}
