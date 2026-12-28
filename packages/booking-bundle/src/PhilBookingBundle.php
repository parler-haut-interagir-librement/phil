<?php

declare(strict_types=1);

namespace Phil\BookingBundle;

use Override;
use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Infrastructure\DependencyInjection\BookingConfiguration;
use Phil\BookingBundle\Infrastructure\DependencyInjection\BookingPageServices;
use Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookingBundle\Infrastructure\Form\GuestBookingType;
use Phil\RateLimit\RateLimitGuard;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Appointments on `phil/reservation-bundle`: the types offered, each with its lengths and its cancellation policy, and
 * the fees of late cancellations and no-shows sent to the application's commerce side; and, once enabled, the page where
 * visitors book, which other sites may frame, and the packages of sessions paid for in advance.
 *
 * ```yaml
 * phil_booking:
 *     charges: App\Booking\StripeAppointmentCharges
 *     appointment_types:
 *         consultation:
 *             resource: 0193a0c4-7f1e-7b55-9a8e-3c1d2e4f5a6b
 *             durations: [30, 60]
 *             step: 15
 *             cancellation:
 *                 notice: 1440
 *                 late_fee: '25.00'
 *                 no_show_fee: '40.00'
 *                 currency: CAD
 *     page:
 *         embed_origins: ['https://example.org']
 *         types:
 *             consultation: { label: 'Consultation' }
 * ```
 *
 * @phpstan-import-type PageConfig from BookingPageServices
 */
final class PhilBookingBundle extends AbstractBundle
{
    #[Override]
    protected string $extensionAlias = 'phil_booking';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new RateLimitGuard());
    }

    /**
     * The entities are mapped, so that the application's migrations create their tables, and the CSRF token of the
     * page's form is declared stateless when the page is enabled.
     */
    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilBookingBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\BookingBundle\Domain\Model',
            ]]]]);
        }

        $page = array_any($builder->getExtensionConfig($this->extensionAlias), static fn (mixed $config): bool => \is_array($config) && \array_key_exists('page', $config) && false !== $config['page']);

        if ($page && $builder->hasExtension('framework')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [GuestBookingType::CSRF_TOKEN_ID]]]);
        }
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
                ->scalarNode('charges')
                    ->info('The service that charges the fees, an implementation of AppointmentCharges; without one, the fees are returned and nothing is charged.')
                    ->defaultNull()
                ->end()
                ->scalarNode('away_periods')
                    ->info('The service that knows when a resource is away, an implementation of AwayPeriods; none by default.')
                    ->defaultNull()
                ->end()
                ->booleanNode('packages')
                    ->info('Packages of sessions paid for in advance, on phil/commerce-stored-value-bundle.')
                    ->defaultFalse()
                ->end()
                ->scalarNode('analytics_site')
                    ->info('The site of phil/analytics-bundle that counts the cancellations of the page by reason; none by default.')
                    ->defaultNull()
                ->end()
                ->append(BookingConfiguration::page())
                ->arrayNode('appointment_types')
                    ->info('The appointment types offered, by identifier.')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('id')
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('resource')
                                ->info('The identifier of the phil/reservation-bundle resource the appointments take.')
                                ->isRequired()
                                ->cannotBeEmpty()
                            ->end()
                            ->arrayNode('durations')
                                ->info('The lengths offered, in minutes; the first is taken when none is asked.')
                                ->isRequired()
                                ->requiresAtLeastOneElement()
                                ->integerPrototype()->end()
                            ->end()
                            ->integerNode('step')
                                ->info("The minutes between two starts taken, from midnight on the resource's clock; the length asked when left out.")
                                ->defaultNull()
                                ->min(1)
                                ->max(AppointmentType::LONGEST)
                            ->end()
                            ->arrayNode('cancellation')
                                ->info('The policy shown with the type and applied to its appointments.')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->integerNode('notice')
                                        ->info('How many minutes before the start a cancellation or a move is still on time.')
                                        ->defaultValue(0)
                                        ->min(0)
                                    ->end()
                                    ->stringNode('late_fee')
                                        ->info('The fee of a cancellation past the notice, as a decimal of the currency.')
                                        ->defaultNull()
                                    ->end()
                                    ->stringNode('no_show_fee')
                                        ->info('The fee of a booked appointment its holder missed, as a decimal of the currency.')
                                        ->defaultNull()
                                    ->end()
                                    ->scalarNode('currency')
                                        ->info('The ISO 4217 code of the fees.')
                                        ->defaultValue('CAD')
                                    ->end()
                                    ->booleanNode('reschedulable')
                                        ->info('Whether a booked appointment may be moved before the notice.')
                                        ->defaultTrue()
                                    ->end()
                                ->end()
                            ->end()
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
        $enabled = true === $config['enabled'];
        $builder->setParameter('phil_booking.enabled', $enabled);

        if (!$enabled) {
            return;
        }

        $services = $container->services();
        $services->set(BinaryKeysListener::class)->tag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
        $services->set(AppointmentTypes::class)
            ->factory([AppointmentTypes::class, 'fromConfiguration'])
            ->args([$config['appointment_types']])
            ->public();
        $services->set(Appointments::class)
            ->args([
                new Reference(Reservations::class),
                new Reference(ReservationRepository::class),
                new Reference(ResourceRepository::class),
                new Reference(AppointmentTypes::class),
                new Reference('clock'),
                \is_string($config['charges']) ? new Reference($config['charges']) : null,
                \is_string($config['away_periods']) ? new Reference($config['away_periods']) : null,
            ])
            ->public();

        /** @var PageConfig $page */
        $page = $config['page'];
        BookingPageServices::register($builder, $page, true === $config['packages'], \is_string($config['analytics_site']) ? $config['analytics_site'] : null);
    }
}
