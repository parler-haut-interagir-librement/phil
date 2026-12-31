<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures\Deployment;

use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Migration\AnnouncingMigration;

/**
 * Changes a table inside the transaction Doctrine opened: MySQL closes it.
 */
final class Version1Altered extends AnnouncingMigration
{
    #[Override]
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Nouvelle carte 🎲.']);
        $this->addSql('CREATE TABLE phil_migration_test (id INTEGER)');
        $this->addSql('ALTER TABLE phil_migration_test ADD COLUMN name VARCHAR(20)');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE phil_migration_test');
    }
}
