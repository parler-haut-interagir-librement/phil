<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional\App\BrokenMigrations;

use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Migration\AnnouncingMigration;
use RuntimeException;

final class Version20261104001100 extends AnnouncingMigration
{
    public static bool $broken = false;

    #[Override]
    public function up(Schema $schema): void
    {
        $this->note(['fr' => '* Réparée.']);

        if (self::$broken) {
            throw new RuntimeException('Broken.');
        }

        $this->addSql('INSERT INTO kept (id) VALUES (1)');
    }
}
