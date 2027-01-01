<?php

declare(strict_types=1);

namespace Phil\Migration\Tests\Unit\Fixtures\Deployment;

use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Migration\AnnouncingMigration;
use Phil\Migration\News;
use RuntimeException;

final class Version2Noted extends AnnouncingMigration
{
    public static string $note = '* Première écriture.';

    public static bool $breaksDown = false;

    #[Override]
    public function up(Schema $schema): void
    {
        if ('' !== self::$note) {
            $this->note(['fr' => self::$note]);
            $this->news(['fr' => new News('Le calendrier', ['Été comme hiver.'], 'https://example.com/calendrier')]);
        }

        $this->addSql('INSERT INTO phil_migration_test (id) VALUES (1)');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        if (self::$breaksDown) {
            throw new RuntimeException('Broken down.');
        }

        $this->note(['fr' => '* Retirée.']);
        $this->addSql('DELETE FROM phil_migration_test');
    }
}
