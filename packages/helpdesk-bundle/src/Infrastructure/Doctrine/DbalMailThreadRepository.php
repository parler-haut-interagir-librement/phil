<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Domain\Repository\MailThreadRepository;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;

/**
 * The mails of the requests kept through DBAL, one row per Message-ID.
 */
final readonly class DbalMailThreadRepository implements MailThreadRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function note(MessageId $mail, ConversationId $conversation, DateTimeImmutable $at): void
    {
        // Read first rather than let the key refuse the insert: on PostgreSQL, a refused insert aborts the transaction
        // the application may hold.
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.HelpdeskTables::MAIL.' WHERE message_id = ?', [$mail->value])) {
            return;
        }

        try {
            $this->connection->insert(
                HelpdeskTables::MAIL,
                ['message_id' => $mail->value, 'conversation_id' => $conversation->value, 'noted_at' => $at],
                ['noted_at' => Types::DATETIME_UTC_IMMUTABLE],
            );
        } catch (UniqueConstraintViolationException) {
            // Noted by another worker between the read and the insert: its request is the first.
        }
    }

    #[Override]
    public function find(array $mails): ?ConversationId
    {
        if ([] === $mails) {
            return null;
        }

        $values = array_map(static fn (MessageId $mail): string => $mail->value, $mails);
        $known = $this->connection->fetchAllKeyValue(
            'SELECT message_id, conversation_id FROM '.HelpdeskTables::MAIL.' WHERE message_id IN (?)',
            [$values],
            [ArrayParameterType::STRING],
        );

        foreach ($values as $value) {
            if (\is_string($known[$value] ?? null)) {
                return ConversationId::fromString($known[$value]);
            }
        }

        return null;
    }
}
