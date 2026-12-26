<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalActingStore;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\DbalDelegationStore;
use Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine\DbalStoresTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Both stores on MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`.
 */
#[CoversClass(DbalDelegationStore::class)]
#[CoversClass(DbalActingStore::class)]
final class MySqlStoresTest extends DbalStoresTestCase
{
    public function testTheIdentifiersOfANewTableCompareByteByByte(): void
    {
        $collations = $this->connection->fetchAllKeyValue("SELECT column_name, collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'test_delegation' AND character_maximum_length = 255");

        self::assertSame(array_fill_keys(['actor_id', 'context', 'granted_by', 'id', 'revoked_by', 'subject_id'], 'utf8mb4_bin'), $this->sorted($collations));
    }

    #[Override]
    protected function foldCaseAndAccents(string $table): void
    {
        $this->connection->executeStatement(\sprintf('ALTER TABLE %s CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $table));
    }

    /**
     * @param array<array-key, mixed> $collations
     *
     * @return array<array-key, mixed>
     */
    private function sorted(array $collations): array
    {
        ksort($collations);

        return $collations;
    }

    #[Override]
    protected function connect(): Connection
    {
        $url = getenv('PHIL_TEST_MYSQL_URL');

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('Set PHIL_TEST_MYSQL_URL to run this test against a real server.');
        }

        return DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
    }
}
