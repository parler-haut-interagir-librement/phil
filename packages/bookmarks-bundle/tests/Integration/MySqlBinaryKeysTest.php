<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineBookmarkRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_bookmark' => ['member', 'target_id'],
            'phil_bookmark_list' => ['member'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoMembersThatDifferByAFinalSpaceIsRefusedAndNeverTakesTheBookmarkOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $bookmarks = new DoctrineBookmarkRepository($entityManager);
        $bookmarks->save(new Bookmark('01JKT0000000000000000000A1', 'ann', new Target('page', 'A'), 'Page', $this->at('2026-12-01')));
        self::assertNull($bookmarks->findByTarget('ann ', new Target('page', 'A')));

        $this->expectException(UniqueConstraintViolationException::class);
        $bookmarks->save(new Bookmark('01JKT0000000000000000000A2', 'ann ', new Target('page', 'A'), 'Page', $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
