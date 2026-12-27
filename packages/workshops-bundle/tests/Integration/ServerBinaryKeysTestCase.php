<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Tests\Integration;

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
use Phil\Reservation\Interval;
use Phil\WorkshopsBundle\Domain\Model\Registration;
use Phil\WorkshopsBundle\Domain\Model\Workshop;
use Phil\WorkshopsBundle\Domain\Model\WorkshopSession;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\WorkshopsBundle\Infrastructure\Doctrine\DoctrineRegistrationRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the registrations of `Ann`, `ann`, `ánn` and `Ann` followed by a space stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_workshops_registration', 'phil_workshops_session', 'phil_workshops_workshop']);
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

        $registrations = new DoctrineRegistrationRepository($entityManager);
        $session = $entityManager->getRepository(WorkshopSession::class)->findOneBy([]);
        self::assertInstanceOf(WorkshopSession::class, $session);

        foreach (['ann', 'ánn', 'Ann '] as $participant) {
            self::assertNull($registrations->live($session, $participant), $participant);
        }

        foreach (['ann' => 2, 'Ann ' => 3] as $participant => $seats) {
            $registrations->save(Registration::confirmed($session, $participant, $seats, $this->at('2026-12-02')));
        }

        foreach (['Ann' => 1, 'ann' => 2, 'Ann ' => 3] as $participant => $seats) {
            self::assertSame($seats, $registrations->live($session, $participant)?->seats(), $participant);
        }
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $workshop = Workshop::create('Dice making', $at);
        $session = WorkshopSession::schedule($workshop, new Interval($this->at('2026-12-20'), $this->at('2026-12-21')), 'America/Toronto', 12);
        $entityManager->persist($workshop);
        $entityManager->persist($session);

        foreach (['Ann', 'bob'] as $participant) {
            $entityManager->persist(Registration::confirmed($session, $participant, 1, $at));
        }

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
        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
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
