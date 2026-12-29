<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle;

use LogicException;
use Override;
use Phil\BenefitDeliverables\Contract\DeliveryAddressProvider;
use Phil\CommerceBundle\Application\OptionSupplementProcessor;
use Phil\CommerceBundle\Application\TaxOrderProcessor;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\CommerceSubscriptionBundle\Application\ConfiguredPhoneRequirement;
use Phil\CommerceSubscriptionBundle\Application\Contract\OrganizationMembership;
use Phil\CommerceSubscriptionBundle\Application\Contract\PhoneRequirement;
use Phil\CommerceSubscriptionBundle\Application\DeliveryAddresses;
use Phil\CommerceSubscriptionBundle\Application\FeatureAccess;
use Phil\CommerceSubscriptionBundle\Application\Gifts;
use Phil\CommerceSubscriptionBundle\Application\Handler\PurgeDeliveryAddressesHandler;
use Phil\CommerceSubscriptionBundle\Application\Message\PurgeDeliveryAddresses;
use Phil\CommerceSubscriptionBundle\Application\OfferSellables;
use Phil\CommerceSubscriptionBundle\Application\PriceIncreases;
use Phil\CommerceSubscriptionBundle\Application\ProrationOrderProcessor;
use Phil\CommerceSubscriptionBundle\Application\Seats;
use Phil\CommerceSubscriptionBundle\Application\Subscriptions;
use Phil\CommerceSubscriptionBundle\Infrastructure\BenefitDeliverables\SubscriberAddresses;
use Phil\CommerceSubscriptionBundle\Infrastructure\Console\PurgeDeliveryAddressesCommand;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineDeliveryAddressRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineGiftRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineOfferRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrinePriceIncreaseRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSeatRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\DoctrineSubscriptionRepository;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\OfferJsonDefaultListener;
use Phil\CommerceSubscriptionBundle\Infrastructure\Privacy\DeliveryAddressPrivacy;
use Phil\CommerceSubscriptionBundle\Infrastructure\Scheduler\DeliveryAddressSchedule;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use ReflectionClass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Scheduler\Schedule;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Subscriptions, a module of the core of commerce: offers in tiers of a family, billing periods counted from an
 * anchor, trials, renewal by an order of the core, dunning after a failed payment, cancellation at the end of the
 * paid period, changes of tier at renewal or at once with proration, gifts, price increases told ahead, and the
 * features each tier unlocks, to a subscriber or to the members of an organization.
 *
 * The module plugs into `phil/commerce-bundle`, and refuses to load without it: offers are sold through the core's
 * `SellableResolver`, under the reference type `offer`. With DoctrineBundle, offers and subscriptions are mapped and
 * stored.
 */
final class PhilCommerceSubscriptionBundle extends AbstractBundle
{
    /** The tags of phil/privacy-bundle, named here since the bundle does not depend on it. */
    private const string PRIVACY_EXPORTER_TAG = 'phil_privacy.exporter';

    private const string PRIVACY_ERASER_TAG = 'phil_privacy.eraser';

    /** The catalogue module's promotions, which the proration runs after when installed. */
    private const string PROMOTION_PROCESSOR = 'Phil\\CommerceCatalogBundle\\Application\\PromotionProcessor';

    #[Override]
    protected string $extensionAlias = 'phil_commerce_subscription';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->integerNode('payment_attempts')
                    ->info('How many failed payments of a renewal end a subscription; it stays past due, with access, until then.')
                    ->defaultValue(3)
                    ->min(1)
                    ->max(10)
                ->end()
                ->integerNode('abandon_pending_after_days')
                    ->info('How many days a subscription whose first period was never paid stays pending before the sweep ends it.')
                    ->defaultValue(7)
                    ->min(1)
                    ->max(365)
                ->end()
                ->integerNode('unpaid_after_days')
                    ->info('How many days a renewal or a change of tier awaits its payment before the sweep counts it as failed: the renewal falls past due, the change is dropped.')
                    ->defaultValue(7)
                    ->min(1)
                    ->max(60)
                ->end()
                ->integerNode('end_past_due_after_days')
                    ->info('How many days a subscription stays past due before the sweep ends it, whatever the payment attempts left.')
                    ->defaultValue(30)
                    ->min(1)
                    ->max(365)
                ->end()
                ->booleanNode('immediate_downgrades')
                    ->info('Whether a change to a lower tier asked at once takes effect at once, prorated, rather than at the next renewal.')
                    ->defaultFalse()
                ->end()
                ->integerNode('gift_redeem_within_days')
                    ->info('How many days the code of a paid gift redeems it.')
                    ->defaultValue(365)
                    ->min(1)
                    ->max(3650)
                ->end()
                ->arrayNode('price_increases')
                    ->info("The notice owed to current subscribers before a price increase applies to them; the defaults follow section 11.2 of Québec's Consumer Protection Act.")
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('minimum_notice_days')
                            ->info('How many days at least separate the notice from the increase.')
                            ->defaultValue(30)
                            ->min(0)
                        ->end()
                        // Each bounded by the other: the minimum below the maximum, the maximum above the minimum.
                        ->integerNode('maximum_notice_days')
                            ->info('How many days at most an increase is announced ahead.')
                            ->defaultValue(90)
                            ->max(365)
                        ->end()
                        ->integerNode('refusal_days')
                            ->info('How many days after it applies the subscriber may still refuse the increase and cancel without charge.')
                            ->defaultValue(30)
                            ->min(0)
                            ->max(365)
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $notice): bool => $notice['maximum_notice_days'] < $notice['minimum_notice_days'])
                        ->thenInvalid('The maximum notice of a price increase is at least its minimum notice.')
                    ->end()
                ->end()
                ->arrayNode('delivery_addresses')
                    ->info('The delivery addresses of the subscriptions that ship something, and their copies frozen in each order.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('retention_days')
                            ->info('How many days after the last shipment an address is erased: once the subscription ended for its own, once the shipment left for a copy.')
                            ->defaultValue(90)
                            ->min(1)
                            ->max(3650)
                        ->end()
                        ->arrayNode('phone_required_methods')
                            ->info('The codes of the delivery methods whose carrier asks for a telephone number; every other method keeps none.')
                            ->scalarPrototype()->cannotBeEmpty()->end()
                        ->end()
                        ->integerNode('purge_batch')
                            ->info('How many addresses and copies each batch of a purge erases.')
                            ->defaultValue(500)
                            ->min(1)
                            ->max(10000)
                        ->end()
                        ->arrayNode('schedule')
                            ->info('The recurring purge, a schedule of Symfony Scheduler consumed from the transport "scheduler_phil_commerce_subscription_addresses".')
                            ->canBeDisabled()
                            ->children()
                                ->scalarNode('frequency')->info('How often the purge runs, as RecurringMessage::every() reads it.')->cannotBeEmpty()->defaultValue('1 day')->end()
                            ->end()
                        ->end()
                        ->scalarNode('lock_factory')
                            ->info('Service id of the LockFactory the command runs under, null for none; the default one is used when FrameworkBundle registers it. Its store must be shared by every host. The schedule takes its lock from scheduler.schedules.')
                            ->defaultValue('lock.factory')
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * The check runs while extensions prepend, the one moment the container knows every registered extension;
     * each extension then loads in a container of its own. The schedule of the purge is made stateful, with only the
     * last missed run sent after a stop; the application's own `scheduler.schedules` passes over these defaults.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('phil_commerce')) {
            throw new LogicException('PhilCommerceSubscriptionBundle is a module of the core of commerce: register PhilCommerceBundle, from phil/commerce-bundle, too.');
        }

        if ($builder->hasExtension('scheduler')) {
            $builder->prependExtensionConfig('scheduler', ['schedules' => [DeliveryAddressSchedule::NAME => ['stateful' => true, 'process_only_last_missed_run' => true]]]);
        }

        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        $container->extension('doctrine', ['orm' => ['mappings' => ['PhilCommerceSubscriptionBundle' => [
            'type' => 'attribute',
            'is_bundle' => false,
            'dir' => __DIR__.'/Domain/Model',
            'prefix' => 'Phil\CommerceSubscriptionBundle\Domain\Model',
        ]]]]);
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{payment_attempts: int, abandon_pending_after_days: int, unpaid_after_days: int, end_past_due_after_days: int, immediate_downgrades: bool, gift_redeem_within_days: int, price_increases: array{minimum_notice_days: int, maximum_notice_days: int, refusal_days: int}, delivery_addresses: array{retention_days: int, phone_required_methods: list<string>, purge_batch: int, schedule: array{enabled: bool, frequency: string}, lock_factory: ?string}} $config */
        $services = $container->services();

        // Every service reads a repository: Doctrine's, below. An application storing the module's data otherwise
        // declares the services itself, with its own adapters.
        if (!$this->hasBundle($builder, 'DoctrineBundle')) {
            return;
        }

        // Tagged by the core's autoconfiguration, as a sellable resolver of the type `offer`.
        $services->set(OfferSellables::class)->autowire()->autoconfigure();
        $services->set(Subscriptions::class)
            ->autowire()
            ->arg('$paymentAttempts', $config['payment_attempts'])
            ->arg('$abandonPendingAfterDays', $config['abandon_pending_after_days'])
            ->arg('$unpaidAfterDays', $config['unpaid_after_days'])
            ->arg('$endPastDueAfterDays', $config['end_past_due_after_days'])
            ->arg('$access', service(FeatureAccess::class))
            ->arg('$immediateDowngrades', $config['immediate_downgrades'])
            ->arg('$addresses', service(DeliveryAddresses::class))
            ->arg('$dispatcher', service('event_dispatcher')->nullOnInvalid())
            ->public();
        $services->set(Gifts::class)
            ->autowire()
            ->arg('$redeemWithinDays', $config['gift_redeem_within_days'])
            ->arg('$access', service(FeatureAccess::class))
            ->arg('$dispatcher', service('event_dispatcher')->nullOnInvalid())
            ->public();
        $services->set(PriceIncreases::class)
            ->autowire()
            ->arg('$minimumNoticeDays', $config['price_increases']['minimum_notice_days'])
            ->arg('$maximumNoticeDays', $config['price_increases']['maximum_notice_days'])
            ->arg('$refusalDays', $config['price_increases']['refusal_days'])
            ->arg('$access', service(FeatureAccess::class))
            ->arg('$dispatcher', service('event_dispatcher')->nullOnInvalid())
            ->public();
        $services->set(Seats::class)->autowire()->arg('$access', service(FeatureAccess::class))->public();
        // The application's membership of organizations, when it declares one.
        $services->set(FeatureAccess::class)
            ->autowire()
            ->arg('$organizations', service(OrganizationMembership::class)->nullOnInvalid())
            ->arg('$clock', service('clock')->nullOnInvalid())
            ->public()
            ->tag('kernel.reset', ['method' => 'reset']);
        // After the options and the promotions, before the taxes, which tax the line once prorated.
        $services->set(ProrationOrderProcessor::class)
            ->autowire()
            ->tag(PhilCommerceBundle::ORDER_PROCESSOR_TAG, ['after' => [OptionSupplementProcessor::class, self::PROMOTION_PROCESSOR], 'before' => TaxOrderProcessor::class]);

        $this->deliveryAddresses($config['delivery_addresses'], $container, $builder);

        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(OfferJsonDefaultListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        // The ports by reflection: the bundle class wires adapters, and names no class of the domain.
        foreach ([DoctrineOfferRepository::class, DoctrineSubscriptionRepository::class, DoctrineGiftRepository::class, DoctrineSeatRepository::class, DoctrineDeliveryAddressRepository::class, DoctrinePriceIncreaseRepository::class] as $adapter) {
            $services->set($adapter)->args([service('doctrine.orm.entity_manager')]);

            foreach (new ReflectionClass($adapter)->getInterfaceNames() as $port) {
                $services->alias($port, $adapter)->public();
            }
        }
    }

    /**
     * The delivery addresses, their purge by a command under a lock when one is found and by a schedule, their part of
     * the access and erasure requests when phil/privacy-bundle is installed, and the addresses of the shipping exports
     * when phil/benefit-deliverables is.
     *
     * @param array{retention_days: int, phone_required_methods: list<string>, purge_batch: int, schedule: array{enabled: bool, frequency: string}, lock_factory: ?string} $config
     */
    private function deliveryAddresses(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $locks = null === $config['lock_factory'] ? null : service($config['lock_factory'])->nullOnInvalid();

        $services->set(ConfiguredPhoneRequirement::class)->args([array_values(array_unique($config['phone_required_methods']))]);
        // The application's own answer, when it declares one.
        $services->alias(PhoneRequirement::class, ConfiguredPhoneRequirement::class);
        $services->set(DeliveryAddresses::class)
            ->autowire()
            ->arg('$retentionDays', $config['retention_days'])
            ->public();
        $services->set(PurgeDeliveryAddressesHandler::class)
            ->autowire()
            ->arg('$clock', service('clock')->nullOnInvalid())
            ->arg('$limit', $config['purge_batch'])
            ->tag('messenger.message_handler', ['handles' => PurgeDeliveryAddresses::class]);

        if (class_exists(Command::class)) {
            $services->set(PurgeDeliveryAddressesCommand::class)
                ->autowire()
                ->arg('$locks', $locks)
                ->arg('$clock', service('clock')->nullOnInvalid())
                ->tag('console.command');
        }

        if ($config['schedule']['enabled'] && class_exists(Schedule::class)) {
            $services->set(DeliveryAddressSchedule::class)
                ->args([$config['schedule']['frequency']])
                ->tag('scheduler.schedule_provider', ['name' => DeliveryAddressSchedule::NAME]);
        }

        if (interface_exists(PersonalDataEraser::class) && $this->hasBundle($builder, 'PhilPrivacyBundle')) {
            $services->set(DeliveryAddressPrivacy::class)
                ->autowire()
                ->tag(self::PRIVACY_EXPORTER_TAG)
                ->tag(self::PRIVACY_ERASER_TAG);
        }

        if (interface_exists(DeliveryAddressProvider::class)) {
            $services->set(SubscriberAddresses::class)->autowire();
            // The application's own answer, when it declares one.
            $services->alias(DeliveryAddressProvider::class, SubscriberAddresses::class);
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
