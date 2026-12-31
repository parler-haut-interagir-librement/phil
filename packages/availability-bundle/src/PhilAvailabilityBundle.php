<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle;

use DateTimeZone;
use LogicException;
use Override;
use Phil\AlmanacBundle\Application\AlmanacFactory;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Holidays\CalendarImportHolidays;
use Phil\Availability\Holidays\DailyRefresh;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\DependencyInjection\AvailabilityServices;
use Phil\AvailabilityBundle\Infrastructure\DependencyInjection\HolidaySourcePass;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\MappingListener;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Phil\AvailabilityBundle\Integration\Almanac\AlmanacCalendar;
use Phil\AvailabilityBundle\Integration\Booking\BookingAwayPeriods;
use Phil\AvailabilityBundle\Integration\Calendar\AbsenceItems;
use Phil\AvailabilityBundle\Integration\Privacy\AvailabilityPrivacy;
use Phil\CalendarImport\Source\EventSource;
use Phil\CalendarImport\Source\IcsUrlSource;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Kernel\AbstractBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The absences, special hours and holidays of the resources of `phil/reservation-bundle`: every new reservation that
 * meets one is refused, with a message for the visitor, and those already made are listed.
 *
 * ```yaml
 * phil_availability:
 *     manager_role: ROLE_AVAILABILITY_MANAGER
 *     retention_days: 90
 *     holidays:
 *         feeds:
 *             quebec: { label: 'Québec', address: '%env(HOLIDAYS_QUEBEC)%' }
 * ```
 *
 * @phpstan-import-type Config from AvailabilityServices
 */
final class PhilAvailabilityBundle extends AbstractBundle
{
    private const string TIME = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';

    #[Override]
    protected string $extensionAlias = 'phil_availability';

    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new IdentifierTypesPass());
        $container->addCompilerPass(new HolidaySourcePass());
    }

    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('manager_role')
                    ->info('The role that manages every resource.')
                    ->cannotBeEmpty()
                    ->defaultValue('ROLE_AVAILABILITY_MANAGER')
                ->end()
                ->booleanNode('self_service')
                    ->info('Whether a person records their own absences.')
                    ->defaultTrue()
                ->end()
                ->integerNode('retention_days')
                    ->info('How long an absence that is over is kept, and a special date that is past.')
                    ->min(1)
                    ->max(3650)
                    ->defaultValue(90)
                ->end()
                ->scalarNode('layout')
                    ->info('The template the pages extend, filling its blocks "title" and "content".')
                    ->cannotBeEmpty()
                    ->defaultValue('@PhilAvailability/layout.html.twig')
                ->end()
                ->booleanNode('calendar')
                    ->info('Shows the absences in the views of phil/calendar-bundle, by the name of the resource alone.')
                    ->defaultFalse()
                ->end()
                ->append(self::holidays())
                ->scalarNode('table_prefix')
                    ->info('The prefix of the four tables.')
                    ->defaultValue(MappingListener::PREFIX)
                    ->validate()
                        ->ifTrue(static fn (mixed $prefix): bool => !\is_string($prefix) || 1 !== preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $prefix))
                        ->thenInvalid('A table prefix is a lowercase letter then up to 39 lowercase letters, digits or "_"; %s is not.')
                    ->end()
                ->end()
            ->end();
    }

    #[Override]
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('doctrine')) {
            $container->extension('doctrine', ['orm' => ['mappings' => ['PhilAvailabilityBundle' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Domain/Model',
                'prefix' => 'Phil\AvailabilityBundle\Domain\Model',
            ]]]]);
        }

        if ($builder->hasExtension('framework') && $builder->hasExtension('security')) {
            $container->extension('framework', ['csrf_protection' => ['stateless_token_ids' => [Pages::CSRF_TOKEN_ID]]]);
        }

        // Before the configuration of the application, whose own value wins, null included.
        if ($builder->hasExtension('phil_booking')) {
            $container->extension('phil_booking', ['away_periods' => BookingAwayPeriods::class], prepend: true);
        }
    }

    /**
     * @param array<array-key, mixed> $config the configuration, processed by the tree above
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        /** @var Config $config */
        AvailabilityServices::register($builder, $config);

        if (interface_exists(EventSource::class)) {
            $builder->register(CalendarImportHolidays::class, CalendarImportHolidays::class)
                ->setArguments([
                    new Definition(IcsUrlSource::class)->setFactory([IcsUrlSource::class, 'create']),
                    new Definition(DateTimeZone::class, [$config['holidays']['refresh']['timezone']]),
                ]);
            $builder->setAlias(HolidaySource::class, CalendarImportHolidays::class);
        }

        self::almanac($builder, $config['holidays']['almanac']);

        if (AvailabilityServices::hasBundle($builder, 'PhilBookingBundle')) {
            $builder->register(BookingAwayPeriods::class, BookingAwayPeriods::class)
                ->setArguments(array_map(static fn (string $id): Reference => new Reference($id), [ResourceRepository::class, AbsenceBook::class, DateRepository::class, HolidayCalendars::class, AwayNotices::class, 'translator']));
        }

        if (AvailabilityServices::hasBundle($builder, 'PhilPrivacyBundle')) {
            $builder->register(AvailabilityPrivacy::class, AvailabilityPrivacy::class)
                ->setArguments([...array_map(static fn (string $id): Reference => new Reference($id), [ResourcePeople::class, AbsenceRepository::class, DateRepository::class, ProfileRepository::class]), $config['table_prefix']])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }

        if (!$config['calendar']) {
            return;
        }

        if (!AvailabilityServices::hasBundle($builder, 'PhilCalendarBundle')) {
            throw new LogicException('phil_availability.calendar needs phil/calendar-bundle: install it and register its bundle.');
        }

        $builder->register(AbsenceItems::class, AbsenceItems::class)
            ->setArguments([new Reference(AbsenceRepository::class), new Reference('translator')])
            ->addTag('phil_calendar.item_source');
    }

    /**
     * @param array{enabled: bool, tags: list<string>} $almanac
     */
    private static function almanac(ContainerBuilder $container, array $almanac): void
    {
        if (!$almanac['enabled']) {
            return;
        }

        if (!AvailabilityServices::hasBundle($container, 'PhilAlmanacBundle')) {
            throw new LogicException('phil_availability.holidays.almanac needs phil/almanac-bundle: install it and register its bundle.');
        }

        $container->register(AlmanacCalendar::class, AlmanacCalendar::class)->setArguments([new Reference(AlmanacFactory::class), $almanac['tags']]);
        $container->setAlias(ComputedHolidays::class, AlmanacCalendar::class);
    }

    /**
     * @return ArrayNodeDefinition<null>
     */
    private static function holidays(): ArrayNodeDefinition
    {
        $holidays = new TreeBuilder('holidays')->getRootNode();
        $holidays
            ->addDefaultsIfNotSet()
            ->children()
                ->arrayNode('almanac')
                    ->info('The dates of phil/almanac-bundle that have one of these tags.')
                    ->canBeEnabled()
                    ->children()
                        ->arrayNode('tags')->requiresAtLeastOneElement()->scalarPrototype()->cannotBeEmpty()->end()->defaultValue(['holiday'])->end()
                    ->end()
                ->end()
                ->arrayNode('feeds')
                    ->info('Calendars of holidays published as iCalendar, by identifier. Needs phil/calendar-import.')
                    ->useAttributeAsKey('id')
                    ->normalizeKeys(false)
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('label')->info('Its name on the pages.')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('address')->info('Its address, from an environment variable: that of a private calendar is a secret.')->isRequired()->cannotBeEmpty()->end()
                        ->end()
                    ->end()
                    ->validate()
                        ->ifTrue(static fn (array $feeds): bool => array_any(array_keys($feeds), static fn (int|string $id): bool => HolidayCalendars::ALMANAC === $id || 1 !== preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', (string) $id)))
                        ->thenInvalid('The identifier of a feed is a lowercase letter then up to 63 lowercase letters, digits, "_" or "-", and not "almanac".')
                    ->end()
                ->end()
                ->arrayNode('refresh')
                    ->info('When the feeds are read: once a day, and again some minutes after a failure.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('time')
                            ->info('When the feeds are read each day, as HH:MM.')
                            ->defaultValue('04:00')
                            ->validate()
                                ->ifTrue(static fn (mixed $time): bool => !\is_string($time) || 1 !== preg_match(self::TIME, $time))
                                ->thenInvalid('The time of the reading is HH:MM in quotes, such as "04:00"; %s is not.')
                            ->end()
                        ->end()
                        ->scalarNode('timezone')
                            ->info('That of the time above, and of the days of a feed whose times are in UTC.')
                            ->defaultValue('UTC')
                            ->validate()
                                ->ifTrue(static fn (mixed $timezone): bool => !\in_array($timezone, DateTimeZone::listIdentifiers(), true))
                                ->thenInvalid('The time zone is an IANA identifier: %s.')
                            ->end()
                        ->end()
                        ->integerNode('retry_minutes')->info('How long after a failure a feed is read again.')->min(DailyRefresh::MIN_RETRY)->max(DailyRefresh::MAX_RETRY)->defaultValue(60)->end()
                    ->end()
                ->end()
            ->end();

        return $holidays;
    }
}
