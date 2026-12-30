<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Tests\Unit\Infrastructure\Privacy;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Infrastructure\Testing\AssertsRawErasure;
use Phil\PrivacyBundle\Infrastructure\Testing\PersonalColumns;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ReservationBundle\Infrastructure\Doctrine\DoctrineReservationRepository;
use Phil\ReservationBundle\Infrastructure\Privacy\ReservationPrivacy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * The access and erasure requests of `ann` on a database read in its raw rows, beside `Ann` and `ann` followed by a
 * space, whose identifiers a collation could take for the same.
 */
abstract class ReservationPrivacyTestCase extends TestCase
{
    use AssertsRawErasure;

    private EntityManager $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 4).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $this->entityManager = new EntityManager($this->connect(), $configuration);
        $this->entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        $tool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->entityManager)) {
            $this->entityManager->getConnection()->close();
        }
    }

    public function testTheExportGivesTheReservationsOfTheHolderOnly(): void
    {
        [$first, $second] = $this->reservations();
        $privacy = new ReservationPrivacy(new DoctrineReservationRepository($this->entityManager));

        self::assertSame(['reservations' => [
            [
                'id' => $first->id,
                'resource' => 'Salle',
                'starts_at' => '2026-12-20T13:00:00-05:00',
                'ends_at' => '2026-12-20T14:00:00-05:00',
                'quantity' => 1,
                'status' => 'confirmed',
                'created_at' => '2026-12-01T09:00:00-05:00',
                'hold_expires_at' => null,
            ],
            [
                'id' => $second->id,
                'resource' => 'Salle',
                'starts_at' => '2026-12-21T13:00:00-05:00',
                'ends_at' => '2026-12-21T14:00:00-05:00',
                'quantity' => 2,
                'status' => 'held',
                'created_at' => '2026-12-01T09:00:00-05:00',
                'hold_expires_at' => '2026-12-01T09:15:00-05:00',
            ],
        ]], $privacy->export(DataSubject::fromString('ann')));
        self::assertSame([], $privacy->export(DataSubject::fromString('ánn')));
    }

    public function testTheErasureTakesTheHolderOffAndKeepsTheUnits(): void
    {
        [$first, $second] = $this->reservations();
        $this->entityManager->clear();
        $connection = $this->entityManager->getConnection();
        $told = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(HolderErasing::class, static function (HolderErasing $event) use (&$told, $connection): void {
            $told[] = [$event->reservationIds, $connection->fetchOne('SELECT COUNT(*) FROM '.Reservation::TABLE.' WHERE holder IS NULL')];
        });
        $privacy = new ReservationPrivacy(new DoctrineReservationRepository($this->entityManager), $dispatcher);

        $report = self::assertErasureLeavesNoPersonalValue($connection, $privacy, DataSubject::fromString('ann'), PersonalColumns::named(Reservation::TABLE, Reservation::TABLE, ['holder'], ['id' => $first->id]));

        self::assertSame([Reservation::TABLE => ErasureEffect::Redacted], $report->effects);
        self::assertEquals([[[$first->id, $second->id], 0]], $told);
        self::assertEqualsCanonicalizing([
            ['holder' => null, 'status' => 'confirmed'],
            ['holder' => null, 'status' => 'held'],
            ['holder' => 'Ann', 'status' => 'confirmed'],
            ['holder' => 'ann ', 'status' => 'confirmed'],
        ], $connection->fetchAllAssociative('SELECT holder, status FROM '.Reservation::TABLE));

        self::assertEquals($report, $privacy->erase(DataSubject::fromString('ann')));
        self::assertCount(1, $told);
    }

    public function testReservationsAreSavedTogether(): void
    {
        $repository = new DoctrineReservationRepository($this->entityManager);
        $room = BookableResource::create('Salle', 9, 'America/Toronto');
        $this->entityManager->persist($room);
        $span = new Interval(new DateTimeImmutable('2026-12-20 13:00 UTC'), new DateTimeImmutable('2026-12-20 14:00 UTC'));

        $repository->saveAll([Reservation::confirmed($room, $span, 1, 'zoe', new DateTimeImmutable('2026-12-01 14:00:00 UTC'))]);

        self::assertCount(1, $repository->ofHolder('zoe'));
    }

    public function testTheErasureNeedsNoDispatcher(): void
    {
        $this->reservations();
        $privacy = new ReservationPrivacy(new DoctrineReservationRepository($this->entityManager));

        $privacy->erase(DataSubject::fromString('ann'));

        self::assertSame([], $privacy->export(DataSubject::fromString('ann')));
    }

    /**
     * @return array{Reservation, Reservation} what `ann` booked, then what they hold
     */
    private function reservations(): array
    {
        $now = new DateTimeImmutable('2026-12-01 14:00:00 UTC');
        $span = static fn (string $day): Interval => new Interval(new DateTimeImmutable($day.' 13:00 America/Toronto'), new DateTimeImmutable($day.' 14:00 America/Toronto'));
        $room = BookableResource::create('Salle', 9, 'America/Toronto');
        $held = Reservation::hold($room, $span('2026-12-21'), 2, 'ann', $now);
        $booked = Reservation::confirmed($room, $span('2026-12-20'), 1, 'ann', $now);

        foreach ([$room, $held, $booked, Reservation::confirmed($room, $span('2026-12-22'), 1, 'Ann', $now), Reservation::confirmed($room, $span('2026-12-23'), 1, 'ann ', $now)] as $entity) {
            $this->entityManager->persist($entity);
        }

        $this->entityManager->flush();

        return [$booked, $held];
    }

    /**
     * The variable of the server's URL, or null for SQLite in memory.
     */
    abstract protected function variable(): ?string;

    private function connect(): Connection
    {
        $variable = $this->variable();

        if (null === $variable) {
            return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        }

        $url = getenv($variable);

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped(\sprintf('Set %s to run this test against a real server.', $variable));
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
