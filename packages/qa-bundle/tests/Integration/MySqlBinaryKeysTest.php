<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Model\Vote;
use Phil\QaBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\QaBundle\Infrastructure\Doctrine\DoctrineQuestionRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineQuestionRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_qa_answer' => ['author'],
            'phil_qa_question' => ['accepted_by', 'author', 'closed_by', 'section'],
            'phil_qa_vote' => ['voter'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoMembersThatDifferByAFinalSpaceIsRefusedAndNeverTakesTheVoteOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $questions = new DoctrineQuestionRepository($entityManager);
        $questions->saveVote(new Vote('01JKT00000000000000000000A', PostKind::Question, '01JKT00000000000000000000A', 'ann', $this->at('2026-12-01')));

        $this->expectException(UniqueConstraintViolationException::class);
        $questions->saveVote(new Vote('01JKT00000000000000000000A', PostKind::Question, '01JKT00000000000000000000A', 'ann ', $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
