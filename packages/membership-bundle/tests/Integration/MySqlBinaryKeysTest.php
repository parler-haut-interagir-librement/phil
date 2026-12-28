<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\MembershipBundle\Domain\Model\AttachedMember;
use Phil\MembershipBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\MembershipBundle\Infrastructure\Doctrine\DoctrineMembershipRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineMembershipRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_membership' => ['member', 'source_reference'],
            'phil_membership_attached' => ['member'],
            'phil_membership_use' => ['beneficiary', 'usage_ref'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    public function testTheSecondOfTwoAttachedMembersThatDifferByAFinalSpaceIsRefused(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);
        $memberships = new DoctrineMembershipRepository($entityManager);
        $memberships->attach(new AttachedMember(self::MEMBERSHIP, 'eve', $this->at('2026-12-01')));
        $memberships->attach(new AttachedMember(self::MEMBERSHIP, 'eve ', $this->at('2026-12-01')));

        $this->expectException(UniqueConstraintViolationException::class);
        $entityManager->flush();
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
