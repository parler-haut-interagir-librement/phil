<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Model\Program;
use Phil\MentoringBundle\Domain\Status\Role;
use Phil\MentoringBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMeetingRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineMentorshipRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineNoteRepository;
use Phil\MentoringBundle\Infrastructure\Doctrine\DoctrineProfileRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineMeetingRepository::class)]
#[CoversClass(DoctrineMentorshipRepository::class)]
#[CoversClass(DoctrineNoteRepository::class)]
#[CoversClass(DoctrineProfileRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_mentoring_mentorship' => ['mentee', 'mentor'],
            'phil_mentoring_note' => ['author'],
            'phil_mentoring_profile' => ['participant'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoMembersThatDifferByAFinalSpaceIsRefusedAndNeverTakesTheProfileOfTheFirst(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $program = Program::create('Coding', $this->at('2026-12-01'));
        $entityManager->persist($program);
        $profiles = new DoctrineProfileRepository($entityManager);
        $profiles->save(Profile::declare($program, 'ann', Role::Mentor, ['php'], ['fr'], 2, $this->at('2026-12-01')));
        self::assertNull($profiles->find($program, 'ann ', Role::Mentor));

        $this->expectException(UniqueConstraintViolationException::class);
        $profiles->save(Profile::declare($program, 'ann ', Role::Mentor, ['php'], ['fr'], 2, $this->at('2026-12-01')));
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
