<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional\App\BrokenMigrations;

use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Migration\AnnouncingMigration;

final class Version20261104001000 extends AnnouncingMigration
{
    #[Override]
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Gardée.']);
        $this->addSql('CREATE TABLE kept (id INTEGER)');
    }
}
