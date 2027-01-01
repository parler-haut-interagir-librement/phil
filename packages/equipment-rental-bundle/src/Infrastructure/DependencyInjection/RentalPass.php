<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use LogicException;
use Override;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\Memory\InMemoryAccessories;
use Phil\EquipmentRental\Memory\InMemoryEquipments;
use Phil\EquipmentRental\Memory\InMemoryKits;
use Phil\EquipmentRental\Memory\InMemoryRentals;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\Contract\RenterRecords;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Application\RentalRetention;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ForgetCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Console\SchemaCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalAccessories;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalEquipments;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalKits;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentalDirectory;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRentals;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\DbalRenterRecords;
use Phil\EquipmentRentalBundle\Infrastructure\Dbal\RentalTables;
use Phil\EquipmentRentalBundle\Integration\Doctrine\RentalSchemaListener;
use Phil\EquipmentRentalBundle\Integration\Privacy\RentalPrivacy;
use Phil\EquipmentRentalBundle\Integration\Reservation\RoomListener;
use Phil\EquipmentRentalBundle\Integration\Reservation\RoomRentals;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTables;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTransactions;
use Phil\StockroomBundle\Infrastructure\DependencyInjection\StockroomServices;
use Phil\UxKitBundle\Application\RecipeNames;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PriorityTaggedServiceTrait;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use Twig\Extra\Intl\IntlExtension;

/**
 * Wires what depends on the other bundles: the stores beside those of the stockroom — on its connection, or in memory —,
 * the rules the application tags, the accessories of the rooms of `phil/reservation-bundle`, the privacy module, and the
 * pages when Twig, the forms, the translator and the UX kit are there.
 */
final readonly class RentalPass implements CompilerPassInterface
{
    use PriorityTaggedServiceTrait;

    /** The tag of the application's own rules, a `Phil\Reservation\Contract\Rule` each. */
    public const string RULE_TAG = 'phil_equipment_rental.rule';

    /** The services the pages need, all of them; the last is that of the bundle of the kit. */
    private const array PAGE_NEEDS = ['twig', 'form.factory', 'translator', 'router', RecipeNames::class];

    /**
     * @throws LogicException when the stockroom bundle is not registered
     */
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(RentalShop::class)) {
            return;
        }

        if (!$container->hasParameter(StockroomServices::CONNECTION)) {
            throw new LogicException('phil/equipment-rental-bundle rents the items of phil/stockroom-bundle: register PhilStockroomBundle.');
        }

        $container->getDefinition(RentalShop::class)->replaceArgument(2, $this->findAndSortTaggedServices(self::RULE_TAG, $container));
        $connection = $container->getParameter(StockroomServices::CONNECTION);

        if (\is_string($connection)) {
            $this->database($container, new Reference($connection));
        } else {
            $this->memory($container);
        }

        $this->rooms($container);
        $this->pages($container, \is_string($connection));
    }

    private function database(ContainerBuilder $container, Reference $connection): void
    {
        $tables = new Reference(RentalTables::class);
        $timezone = new Reference(RentalServices::TIMEZONE);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $container->register(DbalEquipments::class, DbalEquipments::class)->setArguments([$connection, $tables]);
        $container->register(DbalKits::class, DbalKits::class)->setArguments([$connection, $tables]);
        $container->register(DbalAccessories::class, DbalAccessories::class)->setArguments([$connection, $tables]);
        $container->register(DbalRentals::class, DbalRentals::class)->setArguments([$connection, $tables, new Reference(StockroomTransactions::class), $timezone]);
        $container->register(DbalRentalDirectory::class, DbalRentalDirectory::class)
            ->setArguments([$connection, $tables, new Reference(DbalEquipments::class), new Reference(DbalKits::class), $timezone]);
        $container->register(DbalRenterRecords::class, DbalRenterRecords::class)->setArguments([$connection, $tables, new Reference(DbalRentals::class)]);

        $this->alias($container, [
            Equipments::class => DbalEquipments::class,
            Kits::class => DbalKits::class,
            Accessories::class => DbalAccessories::class,
            Rentals::class => DbalRentals::class,
            RentalDirectory::class => DbalRentalDirectory::class,
            RenterRecords::class => DbalRenterRecords::class,
        ]);

        $container->register(HolderErasure::class, HolderErasure::class)->setArguments([new Reference(RenterRecords::class), $events])->setPublic(true);

        if (class_exists(GenerateSchemaEventArgs::class)) {
            // The listener leaves the schemas of the other connections alone.
            $container->register(RentalSchemaListener::class, RentalSchemaListener::class)
                ->setArguments([$connection, $tables])
                ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema']);
        }

        if (class_exists(Command::class)) {
            $container->register(SchemaCommand::class, SchemaCommand::class)->setArguments([$connection, $tables])->addTag('console.command');
            $container->register(ForgetCommand::class, ForgetCommand::class)
                ->setArguments([new Reference(HolderErasure::class), new Reference(RentalRetention::class)])
                ->addTag('console.command');
        }

        if (interface_exists(PersonalDataEraser::class)) {
            $container->register(RentalPrivacy::class, RentalPrivacy::class)
                ->setArguments([new Reference(RentalDirectory::class), new Reference(HolderErasure::class), $tables, new Reference(StockroomTables::class)])
                ->addTag('phil_privacy.exporter')
                ->addTag('phil_privacy.eraser');
        }
    }

    private function memory(ContainerBuilder $container): void
    {
        $stores = [
            Equipments::class => InMemoryEquipments::class,
            Kits::class => InMemoryKits::class,
            Accessories::class => InMemoryAccessories::class,
            Rentals::class => InMemoryRentals::class,
        ];

        foreach ($stores as $store) {
            $container->register($store, $store)->addTag('kernel.reset', ['method' => 'reset']);
        }

        $this->alias($container, $stores);
    }

    private function rooms(ContainerBuilder $container): void
    {
        if (!class_exists(Reservations::class) || !$container->has(Reservations::class) || !$container->has(ReservationRepository::class)) {
            return;
        }

        $desk = new Reference(RentalDesk::class);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);

        $container->register(RoomRentals::class, RoomRentals::class)
            ->setArguments([new Reference(Reservations::class), new Reference(ReservationRepository::class), $desk, $events])
            ->setPublic(true);
        $container->register(RoomListener::class, RoomListener::class)
            ->setArguments([$desk, $events, new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE)])
            ->addTag('kernel.event_listener', ['event' => ReservationConfirmed::class, 'method' => 'confirm'])
            ->addTag('kernel.event_listener', ['event' => ReservationCancelled::class, 'method' => 'cancel']);
    }

    private function pages(ContainerBuilder $container, bool $stored): void
    {
        if (!$stored || !array_all(self::PAGE_NEEDS, $container->has(...))) {
            foreach ([...RentalServices::PAGES, ...RentalServices::PAGE_SERVICES] as $service) {
                $container->removeDefinition($service);
            }

            return;
        }

        // Twig refuses the same extension twice: the application's own is kept, or the one of twig/extra-bundle.
        foreach (array_keys($container->findTaggedServiceIds('twig.extension')) as $id) {
            if (RentalServices::INTL !== $id && IntlExtension::class === $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id)) {
                $container->removeDefinition(RentalServices::INTL);

                return;
            }
        }
    }

    /**
     * @param array<class-string, class-string> $adapters by port
     */
    private function alias(ContainerBuilder $container, array $adapters): void
    {
        foreach ($adapters as $port => $adapter) {
            $container->setAlias($port, $adapter)->setPublic(true);
        }
    }
}
