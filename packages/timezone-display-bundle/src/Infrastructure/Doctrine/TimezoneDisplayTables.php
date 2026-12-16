<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;

/**
 * The table of the accounts' zones, one row per account that chose a zone or declined the offer.
 *
 * On MySQL and MariaDB the account identifier is stored with the `utf8mb4_bin` collation, so that identifiers that
 * differ by case or accent stay two accounts, as PostgreSQL and SQLite keep them.
 */
final class TimezoneDisplayTables
{
    public const string ACCOUNTS = 'phil_timezone_display_accounts';

    /** The longest IANA zone name is 32 characters (`America/Argentina/ComodRivadavia`): room is left for new ones. */
    public const int ZONE_LENGTH = 64;

    private function __construct()
    {
    }

    /**
     * Adds the table when the schema lacks it.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::ACCOUNTS)) {
            return $schema;
        }

        return $schema->edit()->addTable(self::table($platform instanceof AbstractMySQLPlatform))->create();
    }

    private static function table(bool $binary): Table
    {
        $account = Column::editor()->setUnquotedName('account')->setTypeName(Types::STRING)->setLength(AccountTimeZoneStoreInterface::MAX_ACCOUNT_LENGTH);

        if ($binary) {
            $account->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return Table::editor()
            ->setUnquotedName(self::ACCOUNTS)
            ->setColumns(
                $account->create(),
                Column::editor()->setUnquotedName('time_zone')->setTypeName(Types::STRING)->setLength(self::ZONE_LENGTH)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('declined')->setTypeName(Types::BOOLEAN)->setDefaultValue(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('account')->create())
            ->create();
    }
}
