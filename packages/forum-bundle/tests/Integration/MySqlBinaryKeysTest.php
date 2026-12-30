<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\ForumBundle\Domain\Model\Vote;
use Phil\ForumBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ForumBundle\Infrastructure\Doctrine\DoctrineForumRepository;
use Phil\ForumBundle\Tests\Unit\Fixture\DoctrineStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineForumRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_forum_forum' => ['forum_key', 'parent_key'],
            'phil_forum_post' => ['author', 'edited_by'],
            'phil_forum_read_mark' => ['member'],
            'phil_forum_thread' => ['author', 'edited_by', 'forum_key'],
            'phil_forum_vote' => ['voter'],
            'phil_record_version' => ['created_by', 'subject_id', 'subject_table', 'updated_by'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testARowWrittenWithAFinalSpaceIsNeverTakenForTheMemberWithoutIt(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $forum = DoctrineStore::of($entityManager);
        $forum->saveVote(new Vote('01JKP00000000000000000000A', '01JKT00000000000000000000A', 'ann', $this->at('2026-12-01')));
        // As the version before could write it.
        $entityManager->getConnection()->executeStatement("UPDATE phil_forum_vote SET voter = 'ann '");
        $entityManager->clear();

        self::assertNull($forum->vote('01JKP00000000000000000000A', 'ann'));
        $this->expectException(UniqueConstraintViolationException::class);
        $forum->saveVote(new Vote('01JKP00000000000000000000A', '01JKT00000000000000000000A', 'ann', $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
