<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The package's three tables: the rights, one by order and product, their files kept in JSON; the download pages, one
 * by address; and the requests for free products waiting for their confirmation, one by address and product. Of a
 * page or a request, only the SHA-256 of the secret is kept. Dates are written in UTC, as text to the
 * microsecond, so that no database moves them to its own time zone and they sort as written.
 *
 * On MySQL and MariaDB the text columns are stored with the `utf8mb4_bin` collation, so that they compare byte by byte,
 * as PostgreSQL and SQLite compare them.
 */
final class DownloadTables
{
    public const string ENTITLEMENTS = 'phil_download_entitlements';

    public const string PAGES = 'phil_download_pages';

    public const string CLAIMS = 'phil_download_claims';

    private function __construct()
    {
    }

    /**
     * Adds the tables the schema lacks, for the application's migrations.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        $binary = $platform instanceof AbstractMySQLPlatform;
        $text = static function (string $name, int $length, bool $nullable = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };
        $editor = $schema->edit();

        if (!$schema->hasTable(self::ENTITLEMENTS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::ENTITLEMENTS)
                ->setColumns(
                    $text('id', 32),
                    $text('email', 254),
                    $text('order_ref', 128),
                    $text('product', 128),
                    Column::editor()->setUnquotedName('files')->setTypeName(Types::TEXT)->create(),
                    $text('buyer', 800, true),
                    $text('granted_at', 27),
                    $text('revoked_at', 27, true),
                )
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_download_order_product')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('order_ref', 'product')->create(),
                    Index::editor()->setUnquotedName('idx_phil_download_email')->setUnquotedColumnNames('email')->create(),
                    Index::editor()->setUnquotedName('idx_phil_download_product')->setUnquotedColumnNames('product')->create(),
                )
                ->create());
        }

        if (!$schema->hasTable(self::PAGES)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::PAGES)
                ->setColumns($text('email', 254), $text('secret_hash', 64), $text('issued_at', 27))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('email')->create())
                ->setIndexes(Index::editor()->setUnquotedName('uniq_phil_download_page_hash')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('secret_hash')->create())
                ->create());
        }

        if (!$schema->hasTable(self::CLAIMS)) {
            $editor->addTable(Table::editor()
                ->setUnquotedName(self::CLAIMS)
                ->setColumns($text('email', 254), $text('product', 128), $text('secret_hash', 64), $text('requested_at', 27))
                ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('email', 'product')->create())
                ->setIndexes(
                    Index::editor()->setUnquotedName('uniq_phil_download_claim_hash')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('secret_hash')->create(),
                    Index::editor()->setUnquotedName('idx_phil_download_claim_requested')->setUnquotedColumnNames('requested_at')->create(),
                )
                ->create());
        }

        return $editor->create();
    }
}
