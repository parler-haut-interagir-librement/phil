<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Infrastructure\DependencyInjection;

use DateTimeZone;
use Phil\Availability\Contract\AbsenceBook;
use Phil\Availability\Contract\FeedStateStore;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Forwarder;
use Phil\Availability\Holidays\DailyRefresh;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Application\AvailabilityPurge;
use Phil\AvailabilityBundle\Application\AwayNotices;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\Contract\CurrentPerson;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\Message\PurgeAvailability;
use Phil\AvailabilityBundle\Application\Message\RefreshHolidays;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Application\StoredResourceHours;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Domain\ValueObject\StoredDateId;
use Phil\AvailabilityBundle\Infrastructure\Console\PurgeCommand;
use Phil\AvailabilityBundle\Infrastructure\Console\RefreshHolidaysCommand;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineAbsenceBook;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineAbsenceRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineDateRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineFeedStates;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\Doctrine\MappingListener;
use Phil\AvailabilityBundle\Infrastructure\Http\AbsenceController;
use Phil\AvailabilityBundle\Infrastructure\Http\DatesController;
use Phil\AvailabilityBundle\Infrastructure\Http\HolidaysController;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Phil\AvailabilityBundle\Infrastructure\Http\ResourceController;
use Phil\AvailabilityBundle\Infrastructure\Messenger\PurgeAvailabilityHandler;
use Phil\AvailabilityBundle\Infrastructure\Messenger\RefreshHolidaysHandler;
use Phil\AvailabilityBundle\Infrastructure\Scheduler\AvailabilitySchedule;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Phil\AvailabilityBundle\Infrastructure\Security\TokenCurrentPerson;
use Phil\AvailabilityBundle\Infrastructure\Twig\AvailabilityExtension;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\ReservationBundle\Application\Contract\ResourceHours;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The bundle's services, but for the integrations, which the bundle class registers.
 *
 * @internal
 *
 * @phpstan-type Refresh array{time: string, timezone: string, retry_minutes: int}
 * @phpstan-type Holidays array{almanac: array{enabled: bool, tags: list<string>}, feeds: array<string, array{label: string, address: string}>, refresh: Refresh}
 * @phpstan-type Config array{manager_role: string, self_service: bool, retention_days: int, layout: string, calendar: bool, holidays: Holidays, table_prefix: string}
 */
final class AvailabilityServices
{
    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::doctrine($container, $config['table_prefix']);
        self::holidays($container, $config['holidays']);

        $container->register(StoredResourceHours::class, StoredResourceHours::class)
            ->setArguments(self::references(AbsenceBook::class, DateRepository::class, HolidayCalendars::class));
        $container->setAlias(ResourceHours::class, StoredResourceHours::class);
        $container->register(Forwarder::class, Forwarder::class)->setArguments(self::references(AbsenceBook::class));
        $container->register(Absences::class, Absences::class)
            ->setArguments([...self::references(AbsenceRepository::class, ResourceRepository::class, ReservationRepository::class, Forwarder::class, 'clock'), self::optional('event_dispatcher')])
            ->setPublic(true);
        $container->register(SpecialDates::class, SpecialDates::class)
            ->setArguments(self::references(DateRepository::class, ResourceRepository::class, ReservationRepository::class))
            ->setPublic(true);
        $container->register(AwayNotices::class, AwayNotices::class)
            ->setArguments(self::references(ResourceRepository::class, StoredResourceHours::class, Forwarder::class, Reservations::class))
            ->setPublic(true);

        self::tasks($container, $config);

        if (self::hasBundle($container, 'TwigBundle')) {
            $container->register(AvailabilityExtension::class, AvailabilityExtension::class)
                ->setArguments(self::references(AwayNotices::class))
                ->addTag('twig.attribute_extension')
                ->addTag('twig.runtime');
        }

        if (self::hasBundle($container, 'SecurityBundle')) {
            self::pages($container, $config);
        }
    }

    public static function hasBundle(ContainerBuilder $container, string $name): bool
    {
        $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];

        return \is_array($bundles) && \array_key_exists($name, $bundles);
    }

    private static function doctrine(ContainerBuilder $container, string $prefix): void
    {
        foreach ([AbsenceId::class, StoredDateId::class] as $identifier) {
            $container->register($identifier, $identifier)->addResourceTag(IdentifierTypesPass::TAG);
        }

        $container->register(MappingListener::class, MappingListener::class)
            ->setArguments([$prefix])
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);

        $adapters = [
            DoctrineAbsenceBook::class => [AbsenceBook::class],
            DoctrineAbsenceRepository::class => [AbsenceRepository::class],
            DoctrineDateRepository::class => [DateRepository::class],
            DoctrineProfileRepository::class => [ProfileRepository::class, ResourcePeople::class],
            DoctrineFeedStates::class => [FeedStates::class, FeedStateStore::class],
        ];

        foreach ($adapters as $adapter => $ports) {
            $container->register($adapter, $adapter)->setArguments(self::references('doctrine.orm.entity_manager'));

            foreach ($ports as $port) {
                $container->setAlias($port, $adapter)->setPublic(true);
            }
        }

        $container->getDefinition(DoctrineFeedStates::class)->addArgument(self::optional('logger'));
    }

    /**
     * @param Holidays $holidays
     */
    private static function holidays(ContainerBuilder $container, array $holidays): void
    {
        $feeds = $holidays['feeds'];

        if ([] !== $feeds) {
            [$hour, $minute] = array_map(intval(...), explode(':', $holidays['refresh']['time']));
            $container->register(FeedRefresher::class, FeedRefresher::class)->setArguments([
                ...self::references(HolidaySource::class, FeedStates::class, 'clock'),
                new Definition(DailyRefresh::class, [$hour, $minute, new Definition(DateTimeZone::class, [$holidays['refresh']['timezone']]), $holidays['refresh']['retry_minutes']]),
            ]);
        }

        $container->register(HolidayCalendars::class, HolidayCalendars::class)
            ->setArguments([...self::references(ProfileRepository::class, FeedStates::class), array_keys($feeds), self::optional(ComputedHolidays::class)])
            ->setPublic(true);
        $container->register(HolidayFeeds::class, HolidayFeeds::class)
            ->setArguments([
                self::optional(FeedRefresher::class),
                ...self::references(FeedStates::class, 'clock'),
                $feeds,
                self::optional(ComputedHolidays::class),
                self::optional('event_dispatcher'),
                self::optional('logger'),
            ])
            ->setPublic(true);
    }

    /**
     * @param Config $config
     */
    private static function tasks(ContainerBuilder $container, array $config): void
    {
        $container->register(AvailabilityPurge::class, AvailabilityPurge::class)
            ->setArguments([...self::references(AbsenceRepository::class, DateRepository::class, 'clock'), $config['retention_days']])
            ->setPublic(true);
        $container->register(PurgeAvailabilityHandler::class, PurgeAvailabilityHandler::class)
            ->setArguments(self::references(AvailabilityPurge::class))
            ->addTag('messenger.message_handler', ['handles' => PurgeAvailability::class]);
        $container->register(RefreshHolidaysHandler::class, RefreshHolidaysHandler::class)
            ->setArguments(self::references(HolidayFeeds::class))
            ->addTag('messenger.message_handler', ['handles' => RefreshHolidays::class]);

        if (class_exists(Command::class)) {
            $container->register(PurgeCommand::class, PurgeCommand::class)
                ->setArguments(self::references(AvailabilityPurge::class))
                ->addTag('console.command', ['command' => PurgeCommand::NAME, 'description' => PurgeCommand::DESCRIPTION]);
            $container->register(RefreshHolidaysCommand::class, RefreshHolidaysCommand::class)
                ->setArguments(self::references(HolidayFeeds::class))
                ->addTag('console.command', ['command' => RefreshHolidaysCommand::NAME, 'description' => RefreshHolidaysCommand::DESCRIPTION]);
        }

        if (interface_exists(ScheduleProviderInterface::class)) {
            $container->register(AvailabilitySchedule::class, AvailabilitySchedule::class)
                ->setArguments([[] !== $config['holidays']['feeds']])
                ->addTag('scheduler.schedule_provider', ['name' => AvailabilitySchedule::NAME]);
        }
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        $container->register(TokenCurrentPerson::class, TokenCurrentPerson::class)->setArguments(self::references('security.token_storage'));
        $container->setAlias(CurrentPerson::class, TokenCurrentPerson::class);
        $container->register(AvailabilityVoter::class, AvailabilityVoter::class)
            ->setArguments([...self::references('security.access.decision_manager', CurrentPerson::class, ResourcePeople::class), $config['manager_role'], $config['self_service']])
            ->addTag('security.voter');

        if (!self::hasBundle($container, 'TwigBundle') || !self::hasBundle($container, 'PhilUxKitBundle')) {
            return;
        }

        $container->register(Pages::class, Pages::class)->setArguments([
            ...self::references('security.authorization_checker', CurrentPerson::class, ResourcePeople::class, ResourceRepository::class, 'twig', 'router', 'security.csrf.token_manager', 'translator'),
            $config['layout'],
        ]);

        $controllers = [
            AbsenceController::class => self::references(Pages::class, Absences::class, AbsenceRepository::class, ResourceRepository::class, Forwarder::class, 'form.factory', 'clock'),
            DatesController::class => self::references(Pages::class, SpecialDates::class, DateRepository::class, 'form.factory', 'clock'),
            ResourceController::class => self::references(Pages::class, ProfileRepository::class, HolidayFeeds::class, 'form.factory'),
            HolidaysController::class => [...self::references(Pages::class, HolidayFeeds::class), $config['holidays']['refresh']['timezone']],
        ];

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @return list<Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), array_values($ids));
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
