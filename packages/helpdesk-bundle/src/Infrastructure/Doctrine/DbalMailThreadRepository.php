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
use Phil\HelpdeskBundle\Domain\ValueObject\NotedMail;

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
        $this->insert($mail, $conversation, $at);
    }

    #[Override]
    public function claim(MessageId $mail, ConversationId $conversation, DateTimeImmutable $at, callable $work): bool
    {
        // Noted first: another worker with the same mail waits on the key until this transaction ends.
        return $this->connection->transactional(function () use ($mail, $conversation, $at, $work): bool {
            if (!$this->insert($mail, $conversation, $at)) {
                return false;
            }

            $work();

            return true;
        });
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

    #[Override]
    public function ofRequests(array $conversations): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT message_id, conversation_id, noted_at FROM '.HelpdeskTables::MAIL.' WHERE conversation_id IN (?) ORDER BY noted_at, message_id',
            [$this->identifiers($conversations)],
            [ArrayParameterType::STRING],
        );
        $noted = [];

        foreach ($rows as $row) {
            $mail = MessageId::fromHeader($this->text($row['message_id']));

            if ($mail instanceof MessageId) {
                $noted[] = new NotedMail($mail, ConversationId::fromString($this->text($row['conversation_id'])), $this->instant($row['noted_at']));
            }
        }

        return $noted;
    }

    #[Override]
    public function forgetRequests(array $conversations): void
    {
        $this->connection->executeStatement('DELETE FROM '.HelpdeskTables::MAIL.' WHERE conversation_id IN (?)', [$this->identifiers($conversations)], [ArrayParameterType::STRING]);
    }

    /**
     * @return bool false when the mail is noted already: its first request keeps it
     */
    private function insert(MessageId $mail, ConversationId $conversation, DateTimeImmutable $at): bool
    {
        try {
            // A transaction of its own, or a savepoint in the caller's: a key refused leaves the caller's open.
            $this->connection->transactional(static function (Connection $connection) use ($mail, $conversation, $at): void {
                $connection->insert(
                    HelpdeskTables::MAIL,
                    ['message_id' => $mail->value, 'conversation_id' => $conversation->value, 'noted_at' => $at],
                    ['noted_at' => Types::DATETIME_UTC_IMMUTABLE],
                );
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);
        \assert($instant instanceof DateTimeImmutable);

        return $instant;
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param list<ConversationId> $conversations
     *
     * @return list<string>
     */
    private function identifiers(array $conversations): array
    {
        return array_map(static fn (ConversationId $conversation): string => $conversation->value, $conversations);
    }
}
