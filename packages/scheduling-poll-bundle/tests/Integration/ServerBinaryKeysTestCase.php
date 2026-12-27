<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Tests\Integration;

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
use Phil\Resource\ResourceReference;
use Phil\SchedulingPollBundle\Domain\Model\Respondent;
use Phil\SchedulingPollBundle\Domain\Model\SchedulingPoll;
use Phil\SchedulingPollBundle\Domain\Model\Slot;
use Phil\SchedulingPollBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SchedulingPollBundle\Infrastructure\Doctrine\DoctrineRespondentRepository;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the answers of the accounts `Ann`, `ann`, `ánn` and `Ann` followed by a space, and of the addresses `josé@example.org`
 * and `jose@example.org`, stay apart.
 */
abstract class ServerBinaryKeysTestCase extends TestCase
{
    private const string POLL = '0193a000-0000-7000-8000-000000000001';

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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_scheduling_poll', 'phil_scheduling_poll_respondent', 'phil_scheduling_poll_slot']);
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

        $respondents = new DoctrineRespondentRepository($entityManager);

        foreach (['ann', 'ánn', 'Ann '] as $account) {
            $reference = ResourceReference::of('user', $account);
            self::assertSame([[], 0], [$respondents->ofPerson($reference, null), $respondents->forgetPerson($reference, null)], $account);
        }

        $ann = ResourceReference::of('user', 'ann');
        self::assertTrue($respondents->add($this->respondent('d', 'Other Ann', null, $ann), 10));
        self::assertSame(['Other Ann'], array_map(static fn (Respondent $respondent): ?string => $respondent->name(), $respondents->ofPerson($ann, null)));
        self::assertSame(1, $respondents->forgetPerson($ann, null));
        self::assertSame(['Ann'], array_map(static fn (Respondent $respondent): ?string => $respondent->name(), $respondents->ofPerson(ResourceReference::of('user', 'Ann'), null)));
        self::assertSame(2, $respondents->forgetPerson(ResourceReference::of('user', 'Ann'), 'JOSE@example.org'));
        self::assertSame(1, $respondents->count(self::POLL));
    }

    private function respondent(string $digit, string $name, ?string $email, ?ResourceReference $account): Respondent
    {
        return new Respondent('0193a000-0000-7000-8000-00000000001'.$digit, self::POLL, str_repeat($digit, 32), $name, $this->at('2026-12-01'), $email, $account);
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        $at = $this->at('2026-12-01');
        $entityManager->persist(new SchedulingPoll(self::POLL, 'Game night', ResourceReference::of('user', 'Ann'), 'America/Toronto', $this->at('2026-12-20'), $at));
        $entityManager->persist(new Slot('0193a000-0000-7000-8000-000000000002', self::POLL, 0, $this->at('2026-12-24'), $this->at('2026-12-25')));
        $entityManager->persist($this->respondent('a', 'Ann', null, ResourceReference::of('user', 'Ann')));
        $entityManager->persist($this->respondent('b', 'Bob', null, ResourceReference::of('user', 'bob')));
        $entityManager->persist($this->respondent('c', 'José', 'Jose@example.org', null));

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
