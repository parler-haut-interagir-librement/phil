<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\BookingBundle\Domain\Model\BookingLink;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Domain\Model\TimeProposal;
use Phil\BookingBundle\Domain\ValueObject\GuestDetails;
use Phil\BookingBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineBookingLinkRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineGuestAppointmentRepository;
use Phil\BookingBundle\Infrastructure\Doctrine\DoctrineSessionPackageRepository;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the packages of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the appointments of
 * `josé@example.org` and `jose@example.org`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private ?Connection $connection = null;

    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    public function testAnInstallOfTheVersionBeforeIsMigratedWithItsRowsKept(): void
    {
        $before = $this->entityManager();
        $this->createTables($before);
        $this->populate($before);

        $connection = $before->getConnection();
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_booking_appointment', 'phil_booking_link', 'phil_booking_package', 'phil_booking_proposal']);
        $rows = $read();
        self::assertNotContains([], $rows);

        $entityManager = $this->entityManager(new BinaryKeysListener());
        $manager = $connection->createSchemaManager();

        foreach ($this->schema($entityManager)->getTables() as $table) {
            $name = $table->getObjectName()->getUnqualifiedName()->getValue();
            $manager->alterTable($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table));
            self::assertTrue($manager->createComparator()->compareTables($manager->introspectTableByUnquotedName($name), $table)->isEmpty(), $name);
        }

        self::assertEqualsCanonicalizing($rows, $read());

        $packages = new DoctrineSessionPackageRepository($entityManager);
        $guests = new DoctrineGuestAppointmentRepository($entityManager);
        $links = new DoctrineBookingLinkRepository($entityManager);

        foreach (['ann', 'ánn', 'Ann '] as $holder) {
            self::assertSame([[], []], [$packages->of($holder), $guests->about($holder)], $holder);
        }

        foreach (['PI_a', 'pi_A', 'pi_a '] as $reference) {
            self::assertNull($packages->byReference($reference), $reference);
        }

        self::assertSame([[], []], [$guests->about('jose@example.org'), $links->ofType('intro')]);

        $entityManager->persist($this->sold('ann', 'pi_A'));
        $entityManager->flush();
        $entityManager->clear();

        self::assertSame(['Ann', 'ann'], [$packages->byReference('pi_a')?->holder, $packages->byReference('pi_A')?->holder]);
        self::assertSame([['pi_a'], ['pi_A']], array_map(static fn (string $holder): array => array_map(static fn (SessionPackage $package): ?string => $package->reference, $packages->of($holder)), ['Ann', 'ann']));
        self::assertSame([1, 1, 1], [\count($guests->about('Ann')), \count($guests->about('JOSÉ@example.org')), \count($links->ofType('Intro'))]);
    }

    private function sold(string $holder, string $reference): SessionPackage
    {
        return SessionPackage::sold($holder, 3, Money::of(5000, Currency::of('CAD')), $this->at('2026-12-01'), reference: $reference);
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $resource = BookableResource::create('Office', 2);
        $entityManager->persist($resource);

        foreach (['Ann', null] as $holder) {
            $reservation = Reservation::confirmed($resource, new Interval($this->at('2027-03-01'), $this->at('2027-03-02')), 1, $holder, $at);
            $entityManager->persist($reservation);
            $entityManager->persist(GuestAppointment::of($reservation->id, 'Intro', new GuestDetails('José', 'josé@example.org'), $this->at('2027-03-02'), $at));
        }

        $entityManager->persist($this->sold('Ann', 'pi_a'));
        $entityManager->persist(BookingLink::create('Intro', 1, $this->at('2027-03-01'), $at));
        $entityManager->persist(TimeProposal::create('Intro', 30, [$this->at('2027-03-01')], $this->at('2027-02-01'), $at));

        $entityManager->flush();
        $entityManager->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
        $this->connection = null;
    }

    /**
     * Without the listener, the mapping is that of the version before, whose keys kept the default collation.
     */
    protected function entityManager(?BinaryKeysListener $listener = null): EntityManager
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $this->variable()));
        }

        $this->connection ??= DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model', \dirname((string) new ReflectionClass(Reservation::class)->getFileName())], true);
        $config->enableNativeLazyObjects(true);

        $entityManager = new EntityManager($this->connection, $config);

        if ($listener instanceof BinaryKeysListener) {
            $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, $listener);
        }

        return $entityManager;
    }

    protected function createTables(EntityManager $entityManager): void
    {
        $tool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    private function schema(EntityManager $entityManager): Schema
    {
        return new SchemaTool($entityManager)->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());
    }

    protected function at(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
