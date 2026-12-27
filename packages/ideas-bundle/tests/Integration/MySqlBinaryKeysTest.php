<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Tests\Integration;

use Override;
use Phil\IdeasBundle\Domain\Model\Support;
use Phil\IdeasBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\IdeasBundle\Infrastructure\Doctrine\DoctrineIdeaRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineIdeaRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_ideas_consultation' => ['board', 'closed_by', 'opened_by'],
            'phil_ideas_idea' => ['author', 'board', 'responded_by'],
            'phil_ideas_support' => ['board', 'member'],
            'phil_ideas_update' => ['author'],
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
        $ideas = new DoctrineIdeaRepository($entityManager);

        self::assertTrue($ideas->saveSupport(new Support('01JKA00000000000000000000A', 'News', 'ann', $this->at('2026-12-01'))));
        // As the version before could write it.
        $entityManager->getConnection()->executeStatement("UPDATE phil_ideas_support SET member = 'ann '");
        $entityManager->clear();

        self::assertNull($ideas->support('01JKA00000000000000000000A', 'ann'));
        self::assertFalse($ideas->saveSupport(new Support('01JKA00000000000000000000A', 'News', 'ann', $this->at('2026-12-01'))));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
