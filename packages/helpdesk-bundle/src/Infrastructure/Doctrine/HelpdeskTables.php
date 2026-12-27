<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;

/**
 * The tables of the help desk: `phil_helpdesk_ticket`, one row per request, named by its conversation, with its queue,
 * status, requester, assignee and moments, in UTC; `phil_helpdesk_mail`, the request each email belongs to, by
 * Message-ID; and `phil_helpdesk_agent`, the agents the help desk brought into the conversation of each request, whom it
 * takes out again.
 */
final class HelpdeskTables
{
    public const string TICKET = 'phil_helpdesk_ticket';

    public const string MAIL = 'phil_helpdesk_mail';

    public const string AGENT = 'phil_helpdesk_agent';

    private function __construct()
    {
    }

    /**
     * The schema with the tables added, each left as it is when the schema already has it. Give the platform the schema
     * is for: on MySQL and MariaDB, the requesters, the assignees and the agents then compare byte by byte, as the
     * participants of the conversations do.
     */
    public static function configure(Schema $schema, ?AbstractPlatform $platform = null): Schema
    {
        if ($schema->hasTable(self::TICKET) && $schema->hasTable(self::MAIL) && $schema->hasTable(self::AGENT)) {
            return $schema;
        }

        $editor = $schema->edit();

        if (!$schema->hasTable(self::TICKET)) {
            $editor->addTable(self::ticket($platform));
        }

        if (!$schema->hasTable(self::MAIL)) {
            $editor->addTable(self::mail());
        }

        if (!$schema->hasTable(self::AGENT)) {
            $editor->addTable(self::agent($platform));
        }

        return $editor->create();
    }

    private static function ticket(?AbstractPlatform $platform): Table
    {
        return Table::editor()
            ->setUnquotedName(self::TICKET)
            ->addColumn(self::column('conversation_id', Types::STRING, true, 36)->edit()->setFixed(true)->create())
            ->addColumn(self::column('queue', Types::STRING, true, 64))
            ->addColumn(self::column('status', Types::STRING, true, 16))
            ->addColumn(self::participant('requester', false, $platform))
            ->addColumn(self::participant('assignee', false, $platform))
            ->addColumn(self::column('opened_at', Types::DATETIME_UTC_IMMUTABLE, true))
            ->addColumn(self::column('updated_at', Types::DATETIME_UTC_IMMUTABLE, true))
            ->addColumn(self::column('closed_at', Types::DATETIME_UTC_IMMUTABLE, false))
            ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('conversation_id')->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_phil_helpdesk_ticket_queue')->setUnquotedColumnNames('queue', 'status', 'updated_at')->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_phil_helpdesk_ticket_requester')->setUnquotedColumnNames('requester', 'updated_at')->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_phil_helpdesk_ticket_assignee')->setUnquotedColumnNames('assignee')->create())
            ->create();
    }

    private static function mail(): Table
    {
        return Table::editor()
            ->setUnquotedName(self::MAIL)
            ->addColumn(self::column('message_id', Types::STRING, true, MessageId::MAX_LENGTH))
            ->addColumn(self::column('conversation_id', Types::STRING, true, 36)->edit()->setFixed(true)->create())
            ->addColumn(self::column('noted_at', Types::DATETIME_UTC_IMMUTABLE, true))
            ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('message_id')->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_phil_helpdesk_mail_conversation')->setUnquotedColumnNames('conversation_id')->create())
            ->create();
    }

    private static function agent(?AbstractPlatform $platform): Table
    {
        return Table::editor()
            ->setUnquotedName(self::AGENT)
            ->addColumn(self::column('conversation_id', Types::STRING, true, 36)->edit()->setFixed(true)->create())
            ->addColumn(self::participant('agent', true, $platform))
            ->addPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('conversation_id', 'agent')->create())
            ->addIndex(Index::editor()->setUnquotedName('idx_phil_helpdesk_agent')->setUnquotedColumnNames('agent')->create())
            ->create();
    }

    /**
     * A participant's identifier, which the default collation of MySQL and MariaDB would compare without case or accents.
     *
     * @param non-empty-string $name
     */
    private static function participant(string $name, bool $required, ?AbstractPlatform $platform): Column
    {
        $column = self::column($name, Types::STRING, $required, ParticipantId::MAX_LENGTH);

        return $platform instanceof AbstractMySQLPlatform ? $column->edit()->setCharset('utf8mb4')->setCollation('utf8mb4_bin')->create() : $column;
    }

    /**
     * @param non-empty-string $name
     */
    private static function column(string $name, string $type, bool $required, ?int $length = null): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName($type)->setLength($length)->setNotNull($required)->create();
    }
}
