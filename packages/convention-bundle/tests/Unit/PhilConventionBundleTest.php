<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Phil\CalendarBundle\Application\Calendar;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineEventRepository;
use Phil\CalendarBundle\Infrastructure\Doctrine\DoctrineVenueRepository;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\PhilCommerceBundle;
use Phil\ConventionBundle\Application\Frab\FrabExport;
use Phil\ConventionBundle\Application\Import\ProgrammeImport;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Application\ProgrammeCalendar;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Contract\PublishedSessions;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionPurchases;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionRefunds;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionSellables;
use Phil\ConventionBundle\Infrastructure\Doctrine\DbalProgrammeStore;
use Phil\ConventionBundle\Infrastructure\Doctrine\ProgrammeSchemaListener;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\ConventionBundle\PhilConventionBundle;
use Phil\ConventionBundle\Tests\Unit\Fixture\InMemoryEvents;
use Phil\ConventionBundle\Tests\Unit\Fixture\InMemoryVenues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(PhilConventionBundle::class)]
final class PhilConventionBundleTest extends TestCase
{
    public function testTheConfigurationIsEnabledByDefault(): void
    {
        $container = $this->load([]);

        self::assertTrue($container->getParameter('phil_convention.enabled'));
        self::assertTrue($container->hasDefinition(Programme::class));
    }

    public function testTheConfigurationCanBeDisabled(): void
    {
        $container = $this->load([['enabled' => false]]);

        self::assertFalse($container->getParameter('phil_convention.enabled'));
        self::assertFalse($container->hasDefinition(Programme::class));
        self::assertFalse($container->hasAlias(ProgrammeStore::class));
    }

    public function testTheAlias(): void
    {
        self::assertSame('phil_convention', $this->extension()->getAlias());
    }

    public function testTheDoctrineStoreIsTheDefault(): void
    {
        $container = $this->load([]);

        self::assertSame(DbalProgrammeStore::class, (string) $container->getAlias(ProgrammeStore::class));
        self::assertTrue($container->getAlias(ProgrammeStore::class)->isPublic());
        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $container->getDefinition(DbalProgrammeStore::class)->getArguments());

        $listener = $container->getDefinition(ProgrammeSchemaListener::class);

        self::assertEquals([new Reference('doctrine.dbal.default_connection')], $listener->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $listener->getTag('doctrine.event_listener'));
        self::assertFalse($container->hasDefinition(InMemoryProgrammeStore::class));
    }

    public function testTheDoctrineStoreIsNamed(): void
    {
        self::assertSame(DbalProgrammeStore::class, (string) $this->load([['store' => 'doctrine']])->getAlias(ProgrammeStore::class));
    }

    public function testAnotherConnection(): void
    {
        $container = $this->load([['connection' => 'programme']]);

        self::assertEquals([new Reference('doctrine.dbal.programme_connection')], $container->getDefinition(DbalProgrammeStore::class)->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'programme']], $container->getDefinition(ProgrammeSchemaListener::class)->getTag('doctrine.event_listener'));
    }

    public function testTheMemoryStore(): void
    {
        $container = $this->load([['store' => 'memory']]);

        self::assertSame(InMemoryProgrammeStore::class, (string) $container->getAlias(ProgrammeStore::class));
        self::assertTrue($container->getAlias(ProgrammeStore::class)->isPublic());
        self::assertSame([['method' => 'reset']], $container->getDefinition(InMemoryProgrammeStore::class)->getTag('kernel.reset'));
        self::assertFalse($container->hasDefinition(DbalProgrammeStore::class));
        self::assertFalse($container->hasDefinition(ProgrammeSchemaListener::class));
    }

    public function testTheStoreIsOneOfTwo(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['store' => 'redis']]);
    }

    public function testTheConnectionIsNamed(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['connection' => '']]);
    }

    public function testTheProgrammeAndItsClock(): void
    {
        $container = $this->load([]);
        $programme = $container->getDefinition(Programme::class);

        self::assertTrue($programme->isPublic());
        self::assertEquals([
            new Reference(ProgrammeStore::class),
            new Reference('phil_convention.clock'),
            new Reference('lock.factory'),
            new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference(PublishedSessions::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ], $programme->getArguments());
        self::assertSame(Clock::class, $container->getDefinition('phil_convention.clock')->getClass());
        self::assertSame([Clock::class, 'get'], $container->getDefinition('phil_convention.clock')->getFactory());

        self::assertSame('app.clock', (string) $this->load([['clock' => 'app.clock']])->getAlias('phil_convention.clock'));
    }

    public function testTheLockFactory(): void
    {
        self::assertEquals(new Reference('app.locks'), $this->load([['lock_factory' => 'app.locks']])->getDefinition(Programme::class)->getArgument(2));
    }

    #[TestWith([null])]
    #[TestWith([''])]
    public function testTheLockFactoryIsRequired(?string $factory): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('The sign-ups run under locks: name the service of a LockFactory, or configure framework.lock.');

        $this->load([['lock_factory' => $factory]]);
    }

    public function testTheContainerIsRefusedWhenFrameworkBundleRegistersNoLockFactory(): void
    {
        $container = $this->load([['store' => 'memory', 'calendar' => false]]);

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessageIsOrContains('lock.factory');

        $container->compile(true);
    }

    public function testTheDefaultLockFactoryIsUsedWhenRegistered(): void
    {
        $container = $this->load([['store' => 'memory', 'calendar' => false]]);
        $container->setDefinition('lock.factory', new Definition(LockFactory::class, [new Definition(InMemoryStore::class)]));
        $container->compile(true);

        $programme = $container->get(Programme::class);
        self::assertInstanceOf(Programme::class, $programme);
        self::assertInstanceOf(LockFactory::class, new ReflectionProperty(Programme::class, 'locks')->getValue($programme));
    }

    public function testTheImportAndTheFrabExport(): void
    {
        $container = $this->load([]);
        $import = $container->getDefinition(ProgrammeImport::class);
        $export = $container->getDefinition(FrabExport::class);

        self::assertTrue($import->isPublic());
        self::assertEquals([new Reference(Programme::class), new Reference(ProgrammeStore::class)], $import->getArguments());
        self::assertTrue($export->isPublic());
        self::assertEquals([new Reference(ProgrammeStore::class), null], $export->getArguments());
        self::assertEquals(new Reference('app.names'), $this->load([['public_names' => 'app.names']])->getDefinition(FrabExport::class)->getArgument(1));
    }

    public function testTheSeatsAreSoldWhenTheCommerceBundleIsRegistered(): void
    {
        $container = $this->load([['commerce' => ['tax_category' => 'event_seat']]], ['PhilCommerceBundle' => PhilCommerceBundle::class]);

        self::assertEquals([new Reference(Programme::class), 'event_seat'], $container->getDefinition(SessionSellables::class)->getArguments());
        self::assertSame([[]], $container->getDefinition(SessionSellables::class)->getTag('phil_commerce.sellable_resolver'));
        self::assertEquals([new Reference(OrderRepository::class), new Reference(Programme::class)], $container->getDefinition(SessionPurchases::class)->getArguments());
        self::assertSame([['event' => OrderPurchased::class, 'method' => '__invoke']], $container->getDefinition(SessionPurchases::class)->getTag('kernel.event_listener'));
        self::assertEquals([new Reference(Programme::class)], $container->getDefinition(SessionRefunds::class)->getArguments());
        self::assertSame([['event' => OrderRefunded::class, 'method' => '__invoke']], $container->getDefinition(SessionRefunds::class)->getTag('kernel.event_listener'));
        self::assertSame('convention_seat', $this->load([], ['PhilCommerceBundle' => 'x'])->getDefinition(SessionSellables::class)->getArgument(1));
    }

    public function testNoSeatIsSoldWithoutTheCommerceBundle(): void
    {
        $odd = new ContainerBuilder();
        $odd->setParameter('kernel.bundles', 'PhilCommerceBundle');
        $this->extension()->load([], $odd);

        foreach ([$this->load([]), $this->load([], ['PhilCalendarBundle' => 'x']), $odd] as $container) {
            self::assertFalse($container->hasDefinition(SessionSellables::class));
            self::assertFalse($container->hasDefinition(SessionPurchases::class));
            self::assertFalse($container->hasDefinition(SessionRefunds::class));
        }
    }

    public function testTheTaxCategoryIsNamed(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load([['commerce' => ['tax_category' => '']]]);
    }

    public function testTheCalendar(): void
    {
        $definition = $this->load([['calendar' => ['tags' => ['Convention']]]])->getDefinition(ProgrammeCalendar::class);

        self::assertTrue($definition->isPublic());
        self::assertEquals([
            new Reference(ProgrammeStore::class),
            new Reference(Calendar::class),
            new Reference(DoctrineEventRepository::class),
            new Reference(DoctrineVenueRepository::class),
            ['Convention'],
        ], $definition->getArguments());
        self::assertSame([], $this->load([])->getDefinition(ProgrammeCalendar::class)->getArgument(4));
        self::assertSame(ProgrammeCalendar::class, (string) $this->load([])->getAlias(PublishedSessions::class));
        self::assertFalse($this->load([['calendar' => false]])->hasDefinition(ProgrammeCalendar::class));
        self::assertFalse($this->load([['calendar' => false]])->hasAlias(PublishedSessions::class));
    }

    public function testTheServicesWork(): void
    {
        $container = $this->load([['store' => 'memory', 'clock' => 'clock']]);
        $events = new InMemoryEvents();
        $container->setDefinition('clock', new Definition(MockClock::class, ['2027-04-01', 'UTC']));
        $container->setDefinition(Calendar::class, new Definition(Calendar::class)->setSynthetic(true));
        $container->setDefinition(DoctrineEventRepository::class, new Definition(InMemoryEvents::class)->setSynthetic(true));
        $container->setDefinition(DoctrineVenueRepository::class, new Definition(InMemoryVenues::class)->setSynthetic(true));
        $container->setDefinition('lock.factory', new Definition(LockFactory::class, [new Definition(InMemoryStore::class)]));
        $container->compile(true);
        $container->set(Calendar::class, new Calendar($events));
        $container->set(DoctrineEventRepository::class, $events);
        $container->set(DoctrineVenueRepository::class, new InMemoryVenues());

        $programme = $container->get(Programme::class);
        self::assertInstanceOf(Programme::class, $programme);

        $slot = $programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'));
        $session = $programme->schedule('Partie', $slot->id, $programme->addRoom('Hall', 2)->id);
        $calendar = $container->get(ProgrammeCalendar::class);
        self::assertInstanceOf(ProgrammeCalendar::class, $calendar);

        $event = $calendar->publish($session->id);

        self::assertSame('Partie', $event->title());
        self::assertEquals(new DateTimeImmutable('2027-04-01 UTC'), $programme->signUp($session->id, 'ana')->signedAt);

        $programme->cancelSession($session->id);

        self::assertTrue($event->isCancelled());
    }

    public function testTheDoctrineStoreIsBuilt(): void
    {
        $container = $this->load([['calendar' => false]]);
        $container->setDefinition('doctrine.dbal.default_connection', new Definition(Connection::class)->setSynthetic(true));
        $container->setDefinition('lock.factory', new Definition(LockFactory::class, [new Definition(InMemoryStore::class)]));
        $container->compile(true);
        $container->set('doctrine.dbal.default_connection', DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));

        self::assertInstanceOf(DbalProgrammeStore::class, $container->get(ProgrammeStore::class));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, string>|null $bundles the bundles of the kernel, none registered when null
     */
    private function load(array $configs, ?array $bundles = null): ContainerBuilder
    {
        $container = new ContainerBuilder();

        if (null !== $bundles) {
            $container->setParameter('kernel.bundles', $bundles);
        }

        $this->extension()->load($configs, $container);

        return $container;
    }

    private function extension(): ExtensionInterface
    {
        $extension = new PhilConventionBundle()->getContainerExtension();
        self::assertInstanceOf(ExtensionInterface::class, $extension);

        return $extension;
    }
}
