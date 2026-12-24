<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use Phil\UserBlocksBundle\Application\Contract\InstanceBlocksStoreInterface;
use Phil\UserBlocksBundle\Application\Exception\StoredBlockUnreadable;
use Phil\UserBlocksBundle\Application\InstanceBlock;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\DbalInstanceBlocksStore;
use Phil\UserBlocksBundle\Infrastructure\Doctrine\UserBlocksTables;
use Phil\UserBlocksBundle\Tests\Unit\Fixture\InsertCountingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DbalInstanceBlocksStore::class)]
final class DbalInstanceBlocksStoreTest extends InstanceBlocksStoreTestCase
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (UserBlocksTables::configure(Schema::editor()->create(), 'app_')->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testTheRowsAreKeyedByTarget(): void
    {
        $store = $this->store();
        $store->save(new InstanceBlock(Target::domain('Spam.Example'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01 10:00:00.5')));
        $store->lift('member-1', Target::domain('spam.example'));

        self::assertSame([['target' => 'domain:spam.example', 'level' => 'mute', 'since' => '2026-12-01 10:00:00']], $this->connection->fetchAllAssociative('SELECT target, level, since FROM app_instance_block'));
        self::assertSame([['member' => 'member-1', 'target' => 'domain:spam.example']], $this->connection->fetchAllAssociative('SELECT member, target FROM app_instance_lift'));
    }

    public function testAMeasureChangedIsUpdatedWithoutAnInsert(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => InsertCountingConnection::class]);
        self::assertInstanceOf(InsertCountingConnection::class, $connection);

        foreach (UserBlocksTables::configure(Schema::editor()->create(), 'app_')->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }

        $store = new DbalInstanceBlocksStore($connection, 'app_');
        $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01')));
        $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Ignore, new DateTimeImmutable('2026-12-01')));

        self::assertSame(1, $connection->inserts);
    }

    public function testTheMeasuresComeInTheOrderOfTheirRows(): void
    {
        $this->connection->insert('app_instance_block', ['id' => 2, 'target' => 'group:second', 'level' => 'mute', 'since' => '2026-12-01 10:00:00']);
        $this->connection->insert('app_instance_block', ['id' => 1, 'target' => 'group:first', 'level' => 'mute', 'since' => '2026-12-01 10:00:00']);

        self::assertSame(['group:first', 'group:second'], array_map(static fn (InstanceBlock $block): string => $block->target->key(), $this->store()->all()));
    }

    public function testASaveInsideATransactionOfTheApplication(): void
    {
        $store = $this->store();

        $this->connection->transactional(static function () use ($store): void {
            $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01')));
            $store->save(new InstanceBlock(Target::domain('spam.example'), RestrictionLevel::Mute, new DateTimeImmutable('2026-12-01')));
            $store->lift('member-1', Target::domain('spam.example'));
            $store->lift('member-1', Target::domain('spam.example'));
        });

        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_instance_block'));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM app_instance_lift'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function foreignRows(): iterable
    {
        yield 'unknown level' => ['domain:spam.example', 'shun', 'level'];
        yield 'unknown kind' => ['planet:mars', 'mute', 'target'];
        yield 'no kind' => ['spam.example', 'mute', 'target'];
        yield 'member' => ['member:member-1', 'mute', 'target'];
        yield 'block' => ['domain:spam.example', 'block', 'target'];
        yield 'unreadable domain' => ['domain:', 'mute', 'target'];
    }

    #[DataProvider('foreignRows')]
    public function testARowTheBundleNeverWritesIsRefused(string $target, string $level, string $column): void
    {
        $this->connection->insert('app_instance_block', ['target' => $target, 'level' => $level, 'since' => '2026-12-01 10:00:00']);

        $this->expectException(StoredBlockUnreadable::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The column "%s" of the table "app_instance_block"', $column));

        $this->store()->all();
    }

    public function testAnUnreadableInstantIsRefused(): void
    {
        $this->connection->insert('app_instance_block', ['target' => 'domain:spam.example', 'level' => 'mute', 'since' => 'yesterday']);

        $this->expectException(StoredBlockUnreadable::class);
        $this->expectExceptionMessageIsOrContains('The column "since"');

        $this->store()->all();
    }

    public function testTheDefaultPrefix(): void
    {
        foreach (UserBlocksTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        new DbalInstanceBlocksStore($this->connection)->lift('member-1', Target::group('trolls'));

        self::assertSame('group:trolls', $this->connection->fetchOne('SELECT target FROM phil_user_blocks_instance_lift'));
    }

    #[Override]
    protected function store(): InstanceBlocksStoreInterface
    {
        return new DbalInstanceBlocksStore($this->connection, 'app_');
    }
}
