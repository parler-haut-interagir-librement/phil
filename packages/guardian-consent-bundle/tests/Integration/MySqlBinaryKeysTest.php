<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Integration;

use Override;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineMinorStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineProofStore;
use Phil\GuardianConsentBundle\Infrastructure\Doctrine\DoctrineRequestStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The tables on MySQL 8.4 or MariaDB, whose default collations fold case and accents: the identifiers take
 * `utf8mb4_bin`.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DoctrineMinorStore::class)]
#[CoversClass(DoctrineProofStore::class)]
#[CoversClass(DoctrineRequestStore::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    public function testTheIdentifiersAreBinaryOnTheServer(): void
    {
        $entityManager = $this->entityManager(new BinaryKeysListener());
        $this->createTables($entityManager);

        foreach ([
            'phil_guardian_consent_minor' => ['member_id'],
            'phil_guardian_consent_proof' => ['guardian_id', 'member_id'],
            'phil_guardian_consent_request' => ['guardian_id', 'member_id'],
        ] as $table => $columns) {
            self::assertSame($columns, $entityManager->getConnection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' AND DATA_TYPE = 'varchar' ORDER BY COLUMN_NAME",
                [$table],
            ), $table);
        }
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
