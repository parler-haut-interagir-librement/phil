<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use Closure;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Contract\DepositHolder;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Contract\Rentals;
use Phil\EquipmentRental\DayCount;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Memory\InMemoryAccessories;
use Phil\EquipmentRental\Memory\InMemoryEquipments;
use Phil\EquipmentRental\Memory\InMemoryKits;
use Phil\EquipmentRental\Memory\InMemoryRentals;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use Phil\EquipmentRentalBundle\Application\Contract\RenterRecords;
use Phil\EquipmentRentalBundle\Application\Contract\Renters;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Application\RentalRetention;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ExpireHoldsCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Console\ForgetCommand;
use Phil\EquipmentRentalBundle\Infrastructure\Console\SchemaCommand;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalPass;
use Phil\EquipmentRentalBundle\Infrastructure\DependencyInjection\RentalServices;
use Phil\EquipmentRentalBundle\Infrastructure\Deposit\ManualDeposits;
use Phil\EquipmentRentalBundle\Infrastructure\Form\MomentType;
use Phil\EquipmentRentalBundle\Infrastructure\Http\Pages;
use Phil\EquipmentRentalBundle\Infrastructure\Http\RentalController;
use Phil\EquipmentRentalBundle\Infrastructure\Twig\RentalExtension;
use Phil\EquipmentRentalBundle\Integration\Doctrine\RentalSchemaListener;
use Phil\EquipmentRentalBundle\Integration\Privacy\RentalPrivacy;
use Phil\EquipmentRentalBundle\Integration\Reservation\RoomListener;
use Phil\EquipmentRentalBundle\Integration\Reservation\RoomRentals;
use Phil\EquipmentRentalBundle\PhilEquipmentRentalBundle;
use Phil\Reservation\Availability\AlwaysAvailable;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ReservationRepository;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Phil\Stockroom\Contract\StockReader;
use Phil\Stockroom\Stockroom;
use Phil\StockroomBundle\Infrastructure\DependencyInjection\StockroomServices;
use Phil\UxKitBundle\Application\RecipeNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use stdClass;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Twig\Extra\Intl\IntlExtension;

/**
 * What the container builds, service by service: a missing argument would only show on the page that uses it.
 */
#[CoversClass(PhilEquipmentRentalBundle::class)]
#[CoversClass(RentalServices::class)]
#[CoversClass(RentalPass::class)]
final class WiringTest extends TestCase
{
    private const array APPLICATION = [
        'clock' => Clock::class,
        'event_dispatcher' => EventDispatcherInterface::class,
        'form.factory' => FormFactoryInterface::class,
        'logger' => LoggerInterface::class,
        'router' => RouterInterface::class,
        'security.authorization_checker' => AuthorizationCheckerInterface::class,
        'translator' => TranslatorInterface::class,
        'twig' => Environment::class,
        'connection' => Connection::class,
        RecipeNames::class => RecipeNames::class,
        RentalServices::TIMEZONE => DateTimeZone::class,
    ];

    public function testEveryServiceIsGivenAllThatItsConstructorAsks(): void
    {
        $container = $this->container();
        $checked = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass() ?? $id;

            if (!str_starts_with($class, 'Phil\EquipmentRental') || !class_exists($class)) {
                continue;
            }

            $arguments = array_values($definition->getArguments());
            $parameters = new ReflectionClass($class)->getConstructor()?->getParameters() ?? [];
            self::assertCount(\count($parameters), $arguments, $class);

            foreach ($parameters as $position => $parameter) {
                $argument = $arguments[$position];
                self::assertTrue($this->fits($argument, $parameter), $class.' $'.$parameter->getName());

                if ($argument instanceof Reference && str_starts_with((string) $argument, 'Phil\EquipmentRental') && Renters::class !== (string) $argument) {
                    self::assertTrue($container->has((string) $argument), $class.' needs '.$argument);
                }
            }

            $checked[] = $id;
        }

        foreach ([...RentalServices::PAGES, ...array_diff(RentalServices::PAGE_SERVICES, [RentalServices::INTL]), SchemaCommand::class, ForgetCommand::class, ExpireHoldsCommand::class, RentalSchemaListener::class, RentalPrivacy::class, RoomListener::class, RoomRentals::class] as $service) {
            self::assertContains($service, $checked);
        }
    }

    public function testAnApplicationReachesTheServicesOfTheLibrary(): void
    {
        $container = $this->container();
        $public = [
            RentalShop::class, EquipmentCatalog::class, RentalAvailability::class, RentalDesk::class, RentalCounter::class, RentalDeposits::class,
            RentalRetention::class, HolderErasure::class, RoomRentals::class, ...RentalServices::PAGES,
        ];

        foreach ($public as $service) {
            self::assertTrue($container->getDefinition($service)->isPublic(), $service);
        }

        foreach ([Equipments::class, Kits::class, Accessories::class, Rentals::class, RentalDirectory::class, RenterRecords::class] as $port) {
            self::assertTrue($container->getAlias($port)->isPublic(), $port);
            self::assertTrue($container->hasDefinition((string) $container->getAlias($port)), $port);
        }
    }

    public function testSymfonyFindsTheServicesByTheirTags(): void
    {
        $container = $this->container();
        $tags = static fn (string $service): array => $container->getDefinition($service)->getTags();

        foreach ([SchemaCommand::class, ForgetCommand::class, ExpireHoldsCommand::class] as $command) {
            self::assertSame(['console.command' => [[]]], $tags($command));
        }

        foreach (RentalServices::PAGES as $controller) {
            self::assertSame(['controller.service_arguments' => [[]]], $tags($controller));
        }

        self::assertSame(['doctrine.event_listener' => [['event' => 'postGenerateSchema']]], $tags(RentalSchemaListener::class));
        self::assertSame(['phil_privacy.exporter' => [[]], 'phil_privacy.eraser' => [[]]], $tags(RentalPrivacy::class));
        self::assertSame(['kernel.event_listener' => [['event' => ReservationConfirmed::class, 'method' => 'confirm'], ['event' => ReservationCancelled::class, 'method' => 'cancel']]], $tags(RoomListener::class));
        self::assertSame(['form.type' => [[]]], $tags(MomentType::class));
        self::assertSame(['twig.extension' => [[]]], $tags(RentalServices::INTL));
        self::assertSame(['twig.attribute_extension' => [[]], 'twig.runtime' => [[]]], $tags(RentalExtension::class));
    }

    public function testTheSettingsHaveTheirDefaults(): void
    {
        $container = $this->container();

        self::assertSame(['UTC'], $container->getDefinition(RentalServices::TIMEZONE)->getArguments());
        $shop = $container->getDefinition(RentalShop::class)->getArguments();
        self::assertInstanceOf(Definition::class, $shop[1]);
        self::assertSame(AlwaysAvailable::class, $shop[1]->getClass());
        self::assertSame([[], 30, 60, DayCount::Calendar], \array_slice($shop, 2));
        self::assertSame(365, $container->getDefinition(RentalRetention::class)->getArgument(2));
        self::assertSame(ManualDeposits::class, (string) $container->getAlias(DepositHolder::class));
        self::assertTrue($container->hasDefinition(ManualDeposits::class));
        self::assertFalse($container->hasAlias(Renters::class));
        self::assertTrue($container->getDefinition(RentalController::class)->getArgument(10), 'the deposits are written down by hand');
        self::assertSame(['@PhilEquipmentRental/layout.html.twig', 'ROLE_RENTAL_COUNTER', 'ROLE_RENTAL_ADMIN'], \array_slice($container->getDefinition(Pages::class)->getArguments(), 2, 3));

        foreach (RentalServices::PAGES as $controller) {
            foreach ($container->getDefinition($controller)->getArguments() as $argument) {
                self::assertTrue(!\is_int($argument) || 25 === $argument, 'the lines of a page');
            }
        }
    }

    public function testTheApplicationGivesItsOwnServices(): void
    {
        $container = $this->container(['counter_hours' => 'app.hours', 'deposit_holder' => 'app.deposits', 'renters' => 'app.renters', 'day_count' => 'twenty_four_hours']);

        self::assertEquals(new Reference('app.hours'), $container->getDefinition(RentalShop::class)->getArgument(1));
        self::assertSame(DayCount::TwentyFourHours, $container->getDefinition(RentalShop::class)->getArgument(5));
        self::assertSame('app.deposits', (string) $container->getAlias(DepositHolder::class));
        self::assertSame('app.renters', (string) $container->getAlias(Renters::class));
        self::assertFalse($container->getDefinition(RentalController::class)->getArgument(10));
    }

    public function testTheRulesOfTheApplicationFollowTheirPriority(): void
    {
        $container = $this->container(prepare: static function (ContainerBuilder $container): void {
            $container->register('app.last', stdClass::class)->addTag(RentalPass::RULE_TAG);
            $container->register('app.first', stdClass::class)->addTag(RentalPass::RULE_TAG, ['priority' => 10]);
        });

        self::assertEquals([new Reference('app.first'), new Reference('app.last')], $container->getDefinition(RentalShop::class)->getArgument(2));
    }

    public function testTheStoresInMemoryAreEmptiedBetweenTwoRequests(): void
    {
        $container = $this->container(connection: null);

        foreach ([Equipments::class => InMemoryEquipments::class, Kits::class => InMemoryKits::class, Accessories::class => InMemoryAccessories::class, Rentals::class => InMemoryRentals::class] as $port => $store) {
            self::assertSame($store, (string) $container->getAlias($port));
            self::assertSame(['kernel.reset' => [['method' => 'reset']]], $container->getDefinition($store)->getTags());
        }

        $this->assertNoPage($container);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function neededByThePages(): iterable
    {
        yield 'Twig' => ['twig'];
        yield 'the forms' => ['form.factory'];
        yield 'the translator' => ['translator'];
        yield 'the router' => ['router'];
        yield 'the kit' => [RecipeNames::class];
    }

    #[DataProvider('neededByThePages')]
    public function testThereIsNoPageWithoutWhatTheyNeed(string $missing): void
    {
        $this->assertNoPage($this->container(prepare: static fn (ContainerBuilder $container) => $container->removeDefinition($missing)));
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function neededByTheRooms(): iterable
    {
        yield 'the service of the reservations' => [Reservations::class];
        yield 'their repository' => [ReservationRepository::class];
    }

    /**
     * @param class-string $missing
     */
    #[DataProvider('neededByTheRooms')]
    public function testNoRoomIsFollowedWithoutTheReservations(string $missing): void
    {
        $container = $this->container(prepare: static fn (ContainerBuilder $container) => $container->removeDefinition($missing));

        self::assertFalse($container->hasDefinition(RoomRentals::class));
        self::assertFalse($container->hasDefinition(RoomListener::class));
    }

    public function testTheIntlExtensionOfTheApplicationIsKept(): void
    {
        $container = $this->container(prepare: static function (ContainerBuilder $container): void {
            $container->register('twig.extension.intl', IntlExtension::class)->addTag('twig.extension');
        });

        self::assertFalse($container->hasDefinition(RentalServices::INTL));
        self::assertTrue($container->hasDefinition(Pages::class));
    }

    private function assertNoPage(ContainerBuilder $container): void
    {
        foreach ([...RentalServices::PAGES, ...RentalServices::PAGE_SERVICES] as $service) {
            self::assertFalse($container->hasDefinition($service), $service);
        }

        self::assertTrue($container->hasDefinition(RentalDesk::class));
    }

    private function fits(mixed $argument, ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();
        self::assertInstanceOf(ReflectionNamedType::class, $type);

        if (null === $argument) {
            return $type->allowsNull();
        }

        if ($argument instanceof Reference || $argument instanceof Definition) {
            $class = $argument instanceof Reference ? self::APPLICATION[(string) $argument] ?? (string) $argument : (string) $argument->getClass();

            return is_a($class, $type->getName(), true);
        }

        return \is_object($argument) ? is_a($argument, $type->getName()) : get_debug_type($argument) === $type->getName();
    }

    /**
     * @param array<string, mixed>              $config
     * @param ?Closure(ContainerBuilder): mixed $prepare
     */
    private function container(array $config = [], ?string $connection = 'connection', ?Closure $prepare = null): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $container->setParameter(StockroomServices::CONNECTION, $connection);

        foreach ([...self::APPLICATION, Reservations::class => Reservations::class, ReservationRepository::class => ReservationRepository::class, Stockroom::class => Stockroom::class, StockReader::class => StockReader::class] as $id => $class) {
            $container->register($id, $class);
        }

        if ($prepare instanceof Closure) {
            $prepare($container);
        }

        $extension = new PhilEquipmentRentalBundle()->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([$config], $container);
        new RentalPass()->process($container);

        return $container;
    }
}
