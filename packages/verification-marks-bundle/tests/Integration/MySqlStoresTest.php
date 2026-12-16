<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Integration;

use Override;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\DbalVerificationMarksStore;
use Phil\VerificationMarksBundle\Infrastructure\Doctrine\VerificationMarksTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The store on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents: the text
 * columns take `utf8mb4_bin`.
 */
#[CoversClass(DbalVerificationMarksStore::class)]
#[CoversClass(VerificationMarksTables::class)]
#[Group('mysql')]
final class MySqlStoresTest extends ServerStoresTestCase
{
    public function testTheTextIsBinaryOnTheServer(): void
    {
        self::assertSame(
            ['claim', 'id', 'issuer', 'kind', 'proof', 'revoked_by', 'standing_key', 'subject_id', 'subject_type'],
            $this->connection()->fetchFirstColumn(
                "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLLATION_NAME = 'utf8mb4_bin' ORDER BY COLUMN_NAME",
                [VerificationMarksTables::MARKS],
            ),
        );
    }

    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
