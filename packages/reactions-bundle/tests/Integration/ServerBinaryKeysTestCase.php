<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Tests\Integration;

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
use Phil\ReactionsBundle\Domain\Model\Reaction;
use Phil\ReactionsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ReactionsBundle\Infrastructure\Doctrine\DoctrineReactionRepository;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\TestCase;

/**
 * The tables of the version before on a real server, read from the environment, brought to the binary keys with their
 * rows kept: the reactions of `Ann`, `ann`, `ánn` and `Ann` followed by a space, and the counters of the pages `A`, `a` and `A`
 * followed by a space, stay apart.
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
        $read = static fn (): array => array_map(static fn (string $table): array => $connection->fetchAllAssociative('SELECT * FROM '.$table), ['phil_reaction']);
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

        $reactions = new DoctrineReactionRepository($entityManager->getConnection());
        $page = ResourceReference::of('page', 'A');

        foreach (['ann', 'ánn', 'Ann '] as $member) {
            self::assertSame([[], [], []], [$reactions->of($page, $member), $reactions->ofMember($member), $reactions->chosenBy($member, ['page:A'])], $member);
            $reactions->eraseMember($member);
        }

        foreach (['a', 'A '] as $other) {
            $reactions->eraseContent(ResourceReference::of('page', $other));
            self::assertSame([], $reactions->of(ResourceReference::of('page', $other), 'Ann'), $other);
        }

        self::assertSame([[], []], [$reactions->counts(['page:a']), $reactions->reactors(['page:a'], 5)]);
        self::assertEquals(['page:A' => ['like' => 2]], $reactions->counts(['page:A']));

        $at = $this->at('2026-12-02');
        $reactions->add(Reaction::of('r3', $page, 'ann', 'like', $at));
        $reactions->add(Reaction::of('r4', ResourceReference::of('page', 'a'), 'Ann', 'like', $at));
        $reactions->add(Reaction::of('r5', ResourceReference::of('page', 'A '), 'cleo', 'like', $at));

        self::assertEquals(['page:A' => ['like' => 3], 'page:a' => ['like' => 1], 'page:A ' => ['like' => 1]], $reactions->counts(['page:A', 'page:a', 'page:A ']));
        self::assertEquals(['page:A' => ['like' => ['Ann', 'bob', 'ann']], 'page:a' => ['like' => ['Ann']], 'page:A ' => ['like' => ['cleo']]], $reactions->reactors(['page:A', 'page:a', 'page:A '], 5));

        $reactions->eraseMember('ann');
        self::assertSame(['r1', 'r4'], array_map(static fn (Reaction $reaction): string => $reaction->id, $reactions->ofMember('Ann')));
        $reactions->eraseContent(ResourceReference::of('page', 'a'));
        self::assertEquals(['page:A' => ['like' => 2], 'page:A ' => ['like' => 1]], $reactions->counts(['page:A', 'page:a', 'page:A ']));
    }

    /**
     * The rows, written by the version before.
     */
    private function populate(EntityManager $entityManager): void
    {
        foreach (['r1' => 'Ann', 'r2' => 'bob'] as $id => $member) {
            $entityManager->persist(Reaction::of($id, ResourceReference::of('page', 'A'), $member, 'like', $this->at('2026-12-01')));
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
