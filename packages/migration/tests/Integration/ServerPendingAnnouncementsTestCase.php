<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Integration;

use Doctrine\DBAL\Tools\DsnParser;
use Override;
use Phil\Migration\Dbal\DbalPendingAnnouncements;
use Phil\Migration\Release;
use Phil\Migration\Tests\Unit\Dbal\PendingAnnouncementsTestCase;

/**
 * On a real server read from the environment, where a transaction left open does not lock the other connections out.
 */
abstract class ServerPendingAnnouncementsTestCase extends PendingAnnouncementsTestCase
{
    /**
     * The variable of the server's URL.
     */
    abstract protected function variable(): string;

    #[Override]
    protected function parameters(): array
    {
        $url = getenv($this->variable());

        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped($this->variable().' is not set.');
        }

        return new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse($url);
    }

    public function testTheTransactionLeftOpenByTheMigrationsIsNotTouched(): void
    {
        $connection = $this->connect();
        $connection->executeStatement('CREATE TABLE phil_migration_test (id INTEGER)');
        $connection->beginTransaction();
        $connection->executeStatement('INSERT INTO phil_migration_test (id) VALUES (1)');

        $pending = DbalPendingAnnouncements::beside($connection);
        $pending->replace(['App\\Version1' => new Release([['fr' => '* Un.']])]);

        self::assertSame(1, $connection->getTransactionNestingLevel());
        $connection->rollBack();
        self::assertSame(['App\\Version1'], array_keys($pending->all()));
    }
}
