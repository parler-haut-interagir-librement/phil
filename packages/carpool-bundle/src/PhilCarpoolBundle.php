<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle;

use InvalidArgumentException;
use Override;
use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Domain\Model\CarpoolEvent;
use Phil\CarpoolBundle\Domain\ValueObject\RideOffer;
use Phil\CarpoolBundle\Infrastructure\DependencyInjection\CarpoolServices;
use Phil\CarpoolBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * Carpooling to an event: rides offered there and back, seats asked for and given by the driver, a ceiling on what the
 * whole car pays, a waiting list the team of the event reads, and everything deleted some days after the event.
 *
 * ```yaml
 * phil_carpool:
 *     cost_sharing:
 *         currency: CAD
 *         rate_per_km: '0.54'
 *     directory: App\Carpool\MemberNames
 *     purge:
 *         after_days: 14
 *         schedule: { enabled: true, time: '04:00' }
 * ```
 */
final class PhilCarpoolBundle extends AbstractBundle
{
    private const string TIME = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_carpool';

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')
                    ->info("Registers the bundle's services.")
                    ->defaultTrue()
                ->end()
                ->scalarNode('entity_manager')
                    ->info('The Doctrine entity manager of the tables of the carpool.')
                    ->cannotBeEmpty()
                    ->defaultValue('default')
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, with the blocks "title" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilCarpool/layout.html.twig')
                ->end()
                ->integerNode('max_seats')
                    ->info('The most seats a car has for passengers.')
                    ->min(1)
                    ->max(RideOffer::MAX_SEATS)
                    ->defaultValue(7)
                ->end()
                ->arrayNode('cost_sharing')
                    ->info('The most the passengers of a car pay together: its kilometres at this rate.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('currency')
                            ->info('The ISO 4217 code of the currency of the contributions.')
                            ->defaultValue('CAD')
                            ->validate()
                                ->ifTrue(static fn (mixed $code): bool => !\is_string($code) || 1 !== preg_match('/^[A-Z]{3}$/D', $code))
                                ->thenInvalid('The currency is an ISO 4217 code, such as "CAD"; %s is not.')
                            ->end()
                        ->end()
                        ->scalarNode('rate_per_km')
                            ->info('What a kilometre costs, a decimal in quotes; "0" for free rides only.')
                            ->defaultValue('0.54')
                            ->validate()
                                ->ifTrue(static fn (mixed $rate): bool => !\is_string($rate) || 1 !== preg_match('/^\d{1,6}(?:\.\d{1,4})?$/D', $rate))
                                ->thenInvalid('The rate per kilometre is a decimal in quotes, such as "0.54"; %s is not.')
                            ->end()
                        ->end()
                    ->end()
                    ->validate()
                        // The currency exists, and the rate has no more decimals than it.
                        ->always($this->costs(...))
                    ->end()
                ->end()
                ->scalarNode('geocoder')
                    ->info('The service, a Geocoder of phil/geo, that finds the area typed, to sort the rides by distance; none when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('identity')
                    ->info('The service, a MemberIdentity, that says who reads; the user signed in when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('access')
                    ->info('The service, an EventAccess, that says who takes part in an event and who is of its team; the voters when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('directory')
                    ->info('The service, a MemberDirectory, that gives the names shown.')
                    ->defaultNull()
                ->end()
                ->scalarNode('meetings')
                    ->info('The service, a MemberMeetings, that says who is not to share a car; the blocks of phil/user-blocks-bundle when null.')
                    ->defaultNull()
                ->end()
                ->scalarNode('messages')
                    ->info('The service, a MessageLinks, that gives the page to write to a member; that of phil/conversation-bundle when null.')
                    ->defaultNull()
                ->end()
                ->arrayNode('notifications')
                    ->info('The notification type sent for each event when phil/notifications-bundle is enabled; null sends none.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('seat_requested')->info('To the driver, when a passenger asks for seats.')->defaultValue('carpool.seat_requested')->end()
                        ->scalarNode('seat_proposed')->info('To someone waiting, when the team proposes a place.')->defaultValue('carpool.seat_proposed')->end()
                        ->scalarNode('seat_accepted')->info('To the passenger, when the driver accepts.')->defaultValue('carpool.seat_accepted')->end()
                        ->scalarNode('seat_declined')->info('To the passenger, when the driver says no or takes the seats back.')->defaultValue('carpool.seat_declined')->end()
                        ->scalarNode('seat_withdrawn')->info('To the driver, when a passenger no longer comes.')->defaultValue('carpool.seat_withdrawn')->end()
                        ->scalarNode('ride_changed')->info('To the passengers accepted, when the driver changes the ride.')->defaultValue('carpool.ride_changed')->end()
                        ->scalarNode('ride_cancelled')->info('To the passengers, when the ride no longer takes place.')->defaultValue('carpool.ride_cancelled')->end()
                    ->end()
                ->end()
                ->arrayNode('purge')
                    ->info('The end of what the carpool of an event keeps.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('after_days')
                            ->info('How many days after an event everything is deleted; a ride back may leave until a week after it.')
                            ->min(CarpoolEvent::MARGIN_DAYS)
                            ->max(366)
                            ->defaultValue(14)
                        ->end()
                        ->arrayNode('schedule')
                            ->info('The daily purge on Symfony Scheduler, the schedule "phil_carpool".')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('time')
                                    ->info('Its time of day in UTC, HH:MM.')
                                    ->defaultValue('04:00')
                                    ->validate()
                                        ->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))
                                        ->thenInvalid('The time of the purge is HH:MM in quotes, such as "04:00"; %s is not.')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        // Priority 1: before the passes of the components that collect the tagged services this pass may remove.
        $container->addCompilerPass(new OptionalServicesPass(), priority: 1);
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $mappings = ['mappings' => ['PhilCarpoolBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\CarpoolBundle\Domain\Model',
            ]]];
            $manager = array_last(array_column($builder->getExtensionConfig($this->extensionAlias), 'entity_manager'));
            $container->extension('doctrine', ['orm' => !\is_string($manager) || 'default' === $manager ? $mappings : ['entity_managers' => [$manager => $mappings]]]);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var array{enabled: bool, entity_manager: string, layout: string, max_seats: int, cost_sharing: array{currency: string, rate_per_km: string}, geocoder: ?string, identity: ?string, access: ?string, directory: ?string, meetings: ?string, messages: ?string, notifications: array<string, ?string>, purge: array{after_days: int, schedule: array{enabled: bool, time: string}}} $config */
        $builder->setParameter('phil_carpool.enabled', $config['enabled']);

        if ($config['enabled']) {
            CarpoolServices::register($builder, $config);
        }
    }

    /**
     * @param array{currency: string, rate_per_km: string} $costs
     *
     * @return array{currency: string, rate_per_km: string}
     *
     * @throws InvalidArgumentException when the rate is not an amount of the currency
     */
    private function costs(array $costs): array
    {
        new CostSharing($costs['currency'], $costs['rate_per_km']);

        return $costs;
    }
}
