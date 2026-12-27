<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;
use Override;
use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\Exception\InvalidSpace;
use Phil\Spaces\Exception\InvalidSpaceState;
use Phil\Spaces\ModuleState;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\Spaces\SpaceStateCodec;
use Phil\SpacesBundle\Domain\Model\StoredSpace;
use Phil\SpacesBundle\Infrastructure\Doctrine\DoctrineSpaceStore;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the Doctrine store keeps to, on every database.
 */
abstract class StoreContract extends TestCase
{
    protected Connection $connection;

    protected EntityManagerInterface $entityManager;

    protected DoctrineSpaceStore $store;

    protected SpaceRef $space;

    abstract protected function connect(): Connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->connect();
        $this->entityManager = self::entityManager($this->connection);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        $this->store = new DoctrineSpaceStore($this->entityManager);
        $this->space = new SpaceRef('group', 'chess');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->executeStatement('DROP TABLE IF EXISTS '.StoredSpace::TABLE);
            $this->connection->close();
        }
    }

    public static function entityManager(Connection $connection): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 3).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager($connection, $configuration);
    }

    public function testTheTableIsThatOfTheMapping(): void
    {
        $validator = new SchemaValidator($this->entityManager);
        self::assertSame([], $validator->validateMapping());
        self::assertSame([], array_filter($validator->getUpdateSchemaList(), static fn (string $sql): bool => str_contains($sql, StoredSpace::TABLE)));
    }

    public function testAStateComesBackWhole(): void
    {
        self::assertNull($this->store->find($this->space));
        $state = new SpaceState($this->space, 1, ['forum' => new ModuleState(true, ['welcome' => "Été 🎲 'x'\n\"y\"\\\0", 'size' => 5, 'open' => false])], ['wiki', 'forum'], ['forum.post' => ['member'], 'forum.read' => []]);
        $this->store->save($state, 0);
        self::assertEquals($state, $this->store->find($this->space));
        self::assertEquals($state, $this->other()->find($this->space));
        $changed = $state->withTabOrder([])->withVersion(2);
        $this->store->save($changed, 1);
        // The entity manager already holds the row as it was.
        self::assertEquals([$changed, $changed], [$this->store->find($this->space), $this->other()->find($this->space)]);
        self::assertSame(['kind' => 'group', 'space_id' => 'chess', 'version' => 2], array_map(static fn (mixed $value): mixed => is_numeric($value) ? (int) $value : $value, (array) $this->connection->fetchAssociative('SELECT kind, space_id, version FROM '.StoredSpace::TABLE)));
    }

    public function testTheSecondOfTwoChangesIsRefused(): void
    {
        $this->store->save(new SpaceState($this->space, 1), 0);
        $this->refused(0, 1);
        $this->store->save(new SpaceState($this->space, 2, tabOrder: ['mine']), 1);
        $this->refused(1, 2);
        $this->refused(5, 6);
        self::assertSame(['mine'], $this->store->find($this->space)?->tabOrder);
        self::assertTrue($this->entityManager->isOpen());
    }

    public function testARefusedFirstChangeLeavesTheTransactionOfTheApplicationUsable(): void
    {
        $this->store->save(new SpaceState($this->space, 1), 0);
        $go = new SpaceRef('group', 'go');
        $this->connection->transactional(function () use ($go): void {
            $this->refused(0, 1);
            $this->store->save(new SpaceState($go, 1), 0);
        });
        self::assertSame(1, $this->store->find($go)?->version);
    }

    public function testAChangeGoesWithTheTransactionOfTheApplication(): void
    {
        try {
            $this->connection->transactional(function (): void {
                $this->store->save(new SpaceState($this->space, 1), 0);

                throw new RuntimeException('Failed.');
            });
        } catch (RuntimeException) {
        }

        self::assertNull($this->store->find($this->space));
    }

    /**
     * What the application changed without saving it yet is not written by the store.
     */
    public function testNothingOfTheApplicationIsFlushed(): void
    {
        $this->entityManager->persist(new StoredSpace(new SpaceRef('group', 'pending'), 1, '{}'));
        $this->store->save(new SpaceState($this->space, 1), 0);
        $this->store->save(new SpaceState($this->space, 2), 1);
        $this->store->remove($this->space);
        self::assertEquals(0, $this->connection->createQueryBuilder()->select('COUNT(*)')->from(StoredSpace::TABLE)->fetchOne());
    }

    public function testNamesThatDifferByCaseOrAccentAreThreeSpaces(): void
    {
        foreach (['abc', 'ABC', 'àbc'] as $id) {
            $this->store->save(new SpaceState(new SpaceRef('group', $id), 1, tabOrder: ['t'.bin2hex($id)]), 0);
        }

        $this->store->save(new SpaceState(new SpaceRef('course', 'abc'), 1, tabOrder: ['course']), 0);
        $this->store->remove(new SpaceRef('group', 'ABC'));

        self::assertSame(['t'.bin2hex('abc')], $this->store->find(new SpaceRef('group', 'abc'))?->tabOrder);
        self::assertSame(['t'.bin2hex('àbc')], $this->store->find(new SpaceRef('group', 'àbc'))?->tabOrder);
        self::assertSame(['course'], $this->store->find(new SpaceRef('course', 'abc'))?->tabOrder);
        self::assertNull($this->store->find(new SpaceRef('group', 'ABC')));
    }

    public function testOneMebibyteOfChoicesAtMost(): void
    {
        $texts = array_fill_keys(array_map(static fn (int $number): string => 'text_'.$number, range(1, 52)), str_repeat('a', 10_000));
        $state = static fn (int $length): SpaceState => new SpaceState(new SpaceRef('group', 'chess'), 1, [
            'forum' => new ModuleState(true, $texts),
            'wiki' => new ModuleState(true, $texts),
            'gallery' => new ModuleState(true, ['welcome' => str_repeat('a', $length)]),
        ]);
        $room = SpaceStateCodec::MAX_BYTES - \strlen(SpaceStateCodec::encode($state(0)));
        $this->store->save($state($room), 0);
        self::assertEquals($state($room), $this->store->find($this->space));

        $this->expectExceptionObject(InvalidSpace::because('A space keeps at most 1048576 bytes of choices.'));
        $this->store->save($state($room + 1)->withVersion(2), 1);
    }

    public function testARowOfAnotherSpace(): void
    {
        $this->store->save(new SpaceState($this->space, 1), 0);
        $this->connection->update(StoredSpace::TABLE, ['document' => SpaceStateCodec::encode(new SpaceState(new SpaceRef('group', 'go'), 1))], ['space_id' => 'chess']);
        $this->expectExceptionObject(InvalidSpaceState::because('The stored document belongs to another space.'));
        $this->store->find($this->space);
    }

    /**
     * An application that prefixes its tables does it on the mapping: every query follows.
     */
    public function testATableRenamedByTheApplication(): void
    {
        $entityManager = self::entityManager($this->connection);
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new class {
            public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
            {
                $event->getClassMetadata()->setPrimaryTable(['name' => 'app_'.$event->getClassMetadata()->getTableName()]);
            }
        });
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schema = new SchemaTool($entityManager);
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        try {
            $store = new DoctrineSpaceStore($entityManager);
            $store->save(new SpaceState($this->space, 1), 0);
            $store->save(new SpaceState($this->space, 2), 1);
            self::assertSame(2, $store->find($this->space)?->version);
        } finally {
            $schema->dropSchema($metadata);
        }
    }

    private function refused(int $expected, int $version): void
    {
        try {
            $this->store->save(new SpaceState($this->space, $version, tabOrder: ['theirs']), $expected);
        } catch (ConcurrentModification $concurrentModification) {
            self::assertSame(\sprintf('The space "group:chess" is no longer at version %d.', $expected), $concurrentModification->getMessage());

            return;
        }

        self::fail('The change was not refused.');
    }

    private function other(): DoctrineSpaceStore
    {
        return new DoctrineSpaceStore(self::entityManager($this->connection));
    }
}
