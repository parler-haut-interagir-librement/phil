<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection;

use DateTimeZone;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Contract\DepositHolder;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\DayCount;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\Contract\Renters;
use Phil\EquipmentRentalBundle\Application\RentalRetention;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ExpireHoldsCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Infrastructure\Deposit\ManualDeposits;
use Phil\EquipmentRentalBundle\Infrastructure\Form\MomentType;
use Phil\EquipmentRentalBundle\Infrastructure\Http\Attempts;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CalendarController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\CounterController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\EquipmentController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\HandOverController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\KitController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\MyRentalsController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\NewRentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\Offer;
use Phil\EquipmentRentalBundle\Infrastructure\Http\Pages;
use Phil\EquipmentRentalBundle\Infrastructure\Http\RentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Http\TakeBackController;
use Phil\EquipmentRentalBundle\Infrastructure\Translation\RefusalMessages;
use Phil\EquipmentRentalBundle\Infrastructure\Twig\RentalExtension;
use Phil\Reservation\Availability\AlwaysAvailable;
use Phil\Stockroom\Contract\StockReader;
use Phil\Stockroom\Stockroom;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Extra\Intl\IntlExtension;

/**
 * The services of the configuration, but for the stores and what needs them, which `RentalPass` adds once it knows where
 * the stockroom is kept.
 *
 * @phpstan-type Config array{table_prefix: string, timezone: string, counter_hours: ?string, hold_minutes: int, step: int, day_count: string, deposit_holder: ?string, renters: ?string, keep_days: int, roles: array{counter: string, admin: string}, pages: array{layout: string, per_page: int}}
 */
final class RentalServices
{
    /** The time zone of the counter, as a service. */
    public const string TIMEZONE = 'phil_equipment_rental.timezone';

    /** The extension of twig/intl-extra, unless the application has one. */
    public const string INTL = 'phil_equipment_rental.twig.intl';

    /** The pages, removed when the application has no Twig, no forms or no kit, or keeps its stockroom in memory. */
    public const array PAGES = [
        CounterController::class,
        NewRentalController::class,
        RentalController::class,
        HandOverController::class,
        TakeBackController::class,
        EquipmentController::class,
        CalendarController::class,
        KitController::class,
        MyRentalsController::class,
    ];

    /** What only the pages use. */
    public const array PAGE_SERVICES = [Pages::class, Attempts::class, Offer::class, RefusalMessages::class, RentalExtension::class, MomentType::class, self::INTL];

    private function __construct()
    {
    }

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        $container->register(self::TIMEZONE, DateTimeZone::class)->setArguments([$config['timezone']]);
        $container->register(RentalTables::class, RentalTables::class)->setArguments([$config['table_prefix']]);

        // The rules are those tagged `phil_equipment_rental.rule`, set by RentalPass.
        $container->register(RentalShop::class, RentalShop::class)
            ->setArguments([
                new Reference(self::TIMEZONE),
                null === $config['counter_hours'] ? new Definition(AlwaysAvailable::class) : new Reference($config['counter_hours']),
                [],
                $config['hold_minutes'],
                $config['step'],
                DayCount::from($config['day_count']),
            ])
            ->setPublic(true);

        $container->register(ManualDeposits::class, ManualDeposits::class);
        $container->setAlias(DepositHolder::class, $config['deposit_holder'] ?? ManualDeposits::class);

        if (null !== $config['renters']) {
            $container->setAlias(Renters::class, $config['renters']);
        }

        self::library($container);

        $container->register(RentalRetention::class, RentalRetention::class)
            ->setArguments([new Reference(RentalDesk::class), new Reference('clock'), $config['keep_days'], self::optional('event_dispatcher')])
            ->setPublic(true);

        if (class_exists(Command::class)) {
            $container->register(ExpireHoldsCommand::class, ExpireHoldsCommand::class)->setArguments([new Reference(RentalDesk::class)])->addTag('console.command');
        }

        self::pages($container, $config);
    }

    /**
     * The services of `phil/equipment-rental`.
     */
    private static function library(ContainerBuilder $container): void
    {
        $clock = new Reference('clock');
        $events = self::optional('event_dispatcher');

        $services = [
            EquipmentCatalog::class => [new Reference(Equipments::class), new Reference(Kits::class), new Reference(Accessories::class), new Reference(Rentals::class), new Reference(StockReader::class)],
            RentalAvailability::class => [new Reference(RentalShop::class), new Reference(Equipments::class), new Reference(Rentals::class), new Reference(StockReader::class), $clock],
            RentalDesk::class => [new Reference(RentalShop::class), new Reference(Equipments::class), new Reference(Accessories::class), new Reference(Rentals::class), new Reference(RentalAvailability::class), $clock, $events],
            RentalCounter::class => [new Reference(Equipments::class), new Reference(Rentals::class), new Reference(RentalAvailability::class), new Reference(Stockroom::class), $clock, $events],
            RentalDeposits::class => [new Reference(Rentals::class), new Reference(DepositHolder::class), $clock, $events],
        ];

        foreach ($services as $class => $arguments) {
            $container->register($class, $class)->setArguments($arguments)->setPublic(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        $pages = new Reference(Pages::class);
        $forms = new Reference('form.factory');
        $attempts = new Reference(Attempts::class);
        $directory = new Reference(RentalDirectory::class);
        $stockroom = new Reference(Stockroom::class);
        $offer = new Reference(Offer::class);
        $clock = new Reference('clock');
        $counter = $config['roles']['counter'];
        $admin = $config['roles']['admin'];
        $perPage = $config['pages']['per_page'];

        $container->register(self::INTL, IntlExtension::class)->addTag('twig.extension');
        $container->register(RentalExtension::class, RentalExtension::class)
            ->setArguments([$config['timezone'], self::optional(Renters::class)])
            ->addTag('twig.attribute_extension')
            ->addTag('twig.runtime');
        $container->register(Pages::class, Pages::class)
            ->setArguments([new Reference('twig'), new Reference('router'), $config['pages']['layout'], $counter, $admin, self::optional('security.authorization_checker')]);
        $container->register(RefusalMessages::class, RefusalMessages::class)->setArguments([new Reference('translator'), $directory]);
        $container->register(Attempts::class, Attempts::class)->setArguments([new Reference('translator'), new Reference(RefusalMessages::class)]);
        $container->register(Offer::class, Offer::class)->setArguments([$directory, new Reference(EquipmentCatalog::class)]);

        $container->register(MomentType::class, MomentType::class)->setArguments([new Reference(self::TIMEZONE)])->addTag('form.type');

        $controllers = [
            CounterController::class => [$pages, new Reference(RentalCounter::class), $directory, $clock, $perPage],
            NewRentalController::class => [$pages, $forms, $attempts, $offer, new Reference(RentalDesk::class), new Reference(RentalAvailability::class), $clock],
            RentalController::class => [
                $pages,
                $forms,
                $attempts,
                new Reference(Rentals::class),
                $directory,
                new Reference(RentalDesk::class),
                new Reference(RentalCounter::class),
                new Reference(RentalDeposits::class),
                $stockroom,
                $clock,
                null === $config['deposit_holder'],
            ],
            HandOverController::class => [$pages, $forms, $attempts, new Reference(Rentals::class), $directory, new Reference(RentalCounter::class), $stockroom],
            TakeBackController::class => [$pages, $forms, $attempts, new Reference(Rentals::class), $directory, new Reference(RentalCounter::class), $stockroom],
            EquipmentController::class => [$pages, $forms, $attempts, $directory, new Reference(EquipmentCatalog::class), new Reference(Equipments::class), $stockroom, $perPage],
            CalendarController::class => [$pages, new Reference(EquipmentCatalog::class), new Reference(RentalAvailability::class), new Reference(self::TIMEZONE), $clock],
            KitController::class => [$pages, $forms, $attempts, $offer, $directory, new Reference(EquipmentCatalog::class), new Reference(Kits::class), $perPage],
            MyRentalsController::class => [$pages, $directory, $clock, $perPage, self::optional(Renters::class)],
        ];

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
