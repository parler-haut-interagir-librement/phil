<?php

declare(strict_types=1);

namespace Phil\ReactionsBundle\Tests\Integration;

use Override;
use Phil\ReactionsBundle\Domain\Exception\AlreadyReacted;
use Phil\ReactionsBundle\Domain\Model\Reaction;
use Phil\ReactionsBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ReactionsBundle\Infrastructure\Doctrine\DoctrineReactionRepository;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineReactionRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_reaction' => ['content', 'member_id'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoMembersThatDifferByAFinalSpaceIsRefusedAndNeverTakesTheReactionOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $reactions = new DoctrineReactionRepository($entityManager->getConnection());
        $page = ResourceReference::of('page', 'A');
        $reactions->add(Reaction::of('r1', $page, 'ann', 'like', $this->at('2026-12-01')));

        $this->expectException(AlreadyReacted::class);
        $reactions->add(Reaction::of('r2', $page, 'ann ', 'like', $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
