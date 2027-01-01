<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures\Deployment;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Migration\AnnouncingMigration;
use RuntimeException;

/**
 * Writes as the EntityManager flushes, in a transaction of its own.
 */
final class Version3Transactional extends AnnouncingMigration
{
    public static bool $breaks = false;

    #[Override]
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Troisième.']);
        $this->connection->transactional(static function (Connection $connection): void {
            $connection->executeStatement('INSERT INTO phil_migration_test (id) VALUES (3)');
        });

        if (self::$breaks) {
            throw new RuntimeException('Broken.');
        }

        $this->addSql('INSERT INTO phil_migration_test (id) VALUES (4)');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM phil_migration_test');
    }
}
