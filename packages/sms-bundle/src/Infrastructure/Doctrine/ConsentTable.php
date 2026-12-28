<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\SmsBundle\Domain\ConsentRecord;

/**
 * The table of `DbalConsentStore`: one row per change of consent, only ever added. The identifier orders the records
 * of a number, and the index on the number and the identifier gives its last one without a sort.
 */
final class ConsentTable
{
    public const string NAME = 'phil_sms_consent';

    /** A `+` and at most 18 digits: the longest number a `ConsentRecord` accepts. */
    public const int PHONE_LENGTH = 19;

    private function __construct()
    {
    }

    /**
     * The schema with the table added, for a migration or the schema listener; a schema that has it is returned as is.
     */
    public static function configure(Schema $schema): Schema
    {
        if ($schema->hasTable(self::NAME)) {
            return $schema;
        }

        return $schema->edit()->addTable(Table::editor()
            ->setUnquotedName(self::NAME)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('phone')->setTypeName(Types::STRING)->setLength(self::PHONE_LENGTH)->create(),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('recorded_at')->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->create(),
                Column::editor()->setUnquotedName('source')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('evidence')->setTypeName(Types::STRING)->setLength(ConsentRecord::MAX_EVIDENCE)->create(),
                Column::editor()->setUnquotedName('message_digest')->setTypeName(Types::STRING)->setLength(64)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('message_at')->setTypeName(Types::DATETIME_UTC_IMMUTABLE)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(Index::editor()->setUnquotedName(self::NAME.'_phone')->setUnquotedColumnNames('phone', 'id')->create())
            ->create())->create();
    }
}
