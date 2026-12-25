<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\ConversationBundle\Application\Contract\MessageSealer;
use Phil\ConversationBundle\Domain\Conversation\Kind;
use Phil\ConversationBundle\Domain\Exception\DirectConversationExists;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Model\Conversation;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\Model\Participation;
use Phil\ConversationBundle\Domain\Repository\ConversationRepository;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\InboxEntry;
use Phil\ConversationBundle\Domain\ValueObject\MessageId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * The conversations kept through DBAL, without the ORM, so that a long conversation or a full inbox is read by page:
 * subjects and bodies sealed by the `MessageSealer`, each bound to its row, the name of its master key kept beside it;
 * moments in UTC. A direct conversation carries a key made of the hash of its two participants, unique, so that two
 * participants share a single direct conversation. When two requests start it at once, the later one finds the key
 * taken: nothing of the conversation it was writing is kept, and it says so, under a savepoint when a transaction is
 * open.
 *
 * Each write changes only what its action changes, so that two of them at once never undo each other. `append()` and
 * `forget()` lock the participation first, then the conversation.
 *
 * A row read for a participant is kept only when it names exactly that one: tables created before they compared
 * participants byte by byte also answer for `Ada` when asked for `ada`.
 */
final readonly class DbalConversationRepository implements ConversationRepository
{
    private const string COLUMNS = 'c.id, c.kind, c.subject, c.started_at, c.last_message_at, c.last_sequence';

    private const string PARTICIPATION = 'p.conversation_id, p.participant, p.joined_at, p.read_up_to, p.muted, p.left_at';

    public function __construct(
        private Connection $connection,
        private MessageSealer $sealer,
    ) {
    }

    #[Override]
    public function find(ConversationId $id): ?Conversation
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.ConversationTables::CONVERSATION.' c WHERE c.id = ?', [$id->value]);

        return false === $row ? null : $this->conversation($row);
    }

    #[Override]
    public function start(Conversation $conversation, array $participations, Message $message): void
    {
        $subject = $conversation->subject();
        $values = [
            'id' => $conversation->id->value,
            'kind' => $conversation->kind->value,
            'direct_key' => $conversation->isGroup() ? null : self::directKey(...array_map(static fn (Participation $participation): ParticipantId => $participation->participant, $participations)),
            'subject' => null === $subject ? null : $this->sealer->seal($subject, self::subjectContext($conversation->id)),
            'subject_key' => null === $subject ? null : $this->sealer->currentKey(),
            'started_at' => $conversation->startedAt,
            'last_message_at' => $conversation->lastMessageAt(),
            'last_sequence' => $conversation->lastSequence(),
        ];
        $sealed = $this->sealed($message);

        $this->connection->transactional(function (Connection $connection) use ($values, $participations, $message, $sealed): void {
            try {
                $connection->insert(ConversationTables::CONVERSATION, $values, ['started_at' => Types::DATETIME_UTC_IMMUTABLE, 'last_message_at' => Types::DATETIME_UTC_IMMUTABLE]);
            } catch (UniqueConstraintViolationException) {
                throw DirectConversationExists::create();
            }

            foreach ($participations as $participation) {
                $this->join($participation);
            }

            $this->insert($message, $sealed);
        });
    }

    #[Override]
    public function directBetween(ParticipantId $one, ParticipantId $other): ?Conversation
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.ConversationTables::CONVERSATION.' c WHERE c.direct_key = ?', [self::directKey($one, $other)]);

        return false === $row ? null : $this->conversation($row);
    }

    #[Override]
    public function participations(ConversationId $id): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT '.self::PARTICIPATION.' FROM '.ConversationTables::PARTICIPANT.' p WHERE p.conversation_id = ? ORDER BY p.joined_at, p.participant', [$id->value]);

        return array_map($this->participationOf(...), $rows);
    }

    #[Override]
    public function participation(ConversationId $id, ParticipantId $participant): ?Participation
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::PARTICIPATION.' FROM '.ConversationTables::PARTICIPANT.' p WHERE p.conversation_id = ? AND p.participant = ?', [$id->value, $participant->value]);

        $participation = false === $row ? null : $this->participationOf($row);

        return true === $participation?->participant->equals($participant) ? $participation : null;
    }

    #[Override]
    public function append(Message $message): void
    {
        // Sealed before the transaction: a key management service may take its time, and the rows stay locked meanwhile.
        $sealed = $this->sealed($message);

        $this->connection->transactional(function (Connection $connection) use ($message, $sealed): void {
            $author = $message->author?->value;
            $active = $connection->fetchOne(
                'SELECT participant FROM '.ConversationTables::PARTICIPANT.' WHERE conversation_id = ? AND participant = ? AND left_at IS NULL'.$this->locking(),
                [$message->conversation->value, $author],
            );

            if ($active !== $author) {
                throw NotAParticipant::of($message->conversation->value);
            }

            $this->insert($message, $sealed);
        });
    }

    #[Override]
    public function join(Participation $participation): void
    {
        $this->connection->insert(ConversationTables::PARTICIPANT, [
            'conversation_id' => $participation->conversation->value,
            'participant' => $participation->participant->value,
            'joined_at' => $participation->joinedAt,
            'read_up_to' => $participation->readUpTo(),
            'muted' => $participation->isMuted(),
            'left_at' => $participation->leftAt(),
        ], ['muted' => Types::BOOLEAN, 'left_at' => Types::DATETIME_UTC_IMMUTABLE, 'joined_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function rejoin(ConversationId $id, ParticipantId $participant): void
    {
        $this->connection->update(ConversationTables::PARTICIPANT, ['left_at' => null], $this->place($id, $participant));
    }

    #[Override]
    public function read(ConversationId $id, ParticipantId $participant, int $upTo): void
    {
        $this->connection->executeStatement(
            'UPDATE '.ConversationTables::PARTICIPANT.' SET read_up_to = ? WHERE conversation_id = ? AND participant = ? AND read_up_to < ?',
            [$upTo, $id->value, $participant->value, $upTo],
            [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    #[Override]
    public function mute(ConversationId $id, ParticipantId $participant, bool $muted): void
    {
        $this->connection->update(ConversationTables::PARTICIPANT, ['muted' => $muted], $this->place($id, $participant), ['muted' => Types::BOOLEAN]);
    }

    #[Override]
    public function leave(ConversationId $id, ParticipantId $participant, DateTimeImmutable $at): void
    {
        $this->connection->executeStatement(
            'UPDATE '.ConversationTables::PARTICIPANT.' SET left_at = ? WHERE conversation_id = ? AND participant = ? AND left_at IS NULL',
            [$at, $id->value, $participant->value],
            [Types::DATETIME_UTC_IMMUTABLE, ParameterType::STRING, ParameterType::STRING],
        );
    }

    #[Override]
    public function messages(ConversationId $id, int $limit, ?int $before = null): array
    {
        $sql = 'SELECT seq, id, conversation_id, author, body, sent_at FROM '.ConversationTables::MESSAGE.' WHERE conversation_id = ?';
        $parameters = [$id->value];
        $types = [ParameterType::STRING];

        if (null !== $before) {
            $sql .= ' AND seq < ?';
            $parameters[] = $before;
            $types[] = ParameterType::INTEGER;
        }

        $rows = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql.' ORDER BY seq DESC', $limit), $parameters, $types);

        return array_reverse(array_map($this->message(...), $rows));
    }

    #[Override]
    public function inbox(ParticipantId $participant, int $limit, ?int $before = null): array
    {
        $sql = 'SELECT '.self::COLUMNS.', '.self::PARTICIPATION.', ('
            .'SELECT COUNT(*) FROM '.ConversationTables::MESSAGE.' m WHERE m.conversation_id = c.id AND m.seq > p.read_up_to AND (m.author IS NULL OR m.author <> p.participant)'
            .') AS unread FROM '.ConversationTables::PARTICIPANT.' p JOIN '.ConversationTables::CONVERSATION.' c ON c.id = p.conversation_id'
            .' WHERE p.participant = ? AND p.left_at IS NULL';
        $parameters = [$participant->value];
        $types = [ParameterType::STRING];

        if (null !== $before) {
            $sql .= ' AND c.last_sequence < ?';
            $parameters[] = $before;
            $types[] = ParameterType::INTEGER;
        }

        $rows = $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql.' ORDER BY c.last_sequence DESC', $limit), $parameters, $types);

        return array_map(fn (array $row): InboxEntry => new InboxEntry($this->conversation($row), $this->participationOf($row), $this->integer($row['unread'])), $this->naming($participant, 'participant', $rows));
    }

    #[Override]
    public function unreadConversations(ParticipantId $participant): int
    {
        return $this->integer($this->connection->fetchOne(
            'SELECT COUNT(*) FROM '.ConversationTables::PARTICIPANT.' p JOIN '.ConversationTables::CONVERSATION.' c ON c.id = p.conversation_id'
            .' WHERE p.participant = ? AND p.left_at IS NULL AND c.last_sequence > p.read_up_to',
            [$participant->value],
        ));
    }

    #[Override]
    public function conversationsOf(ParticipantId $participant): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.', '.self::PARTICIPATION.' FROM '.ConversationTables::PARTICIPANT.' p JOIN '.ConversationTables::CONVERSATION.' c ON c.id = p.conversation_id'
            .' WHERE p.participant = ? ORDER BY c.started_at, c.id',
            [$participant->value],
        );

        return array_map(fn (array $row): InboxEntry => new InboxEntry($this->conversation($row), $this->participationOf($row), 0), $this->naming($participant, 'participant', $rows));
    }

    #[Override]
    public function messagesBy(ParticipantId $participant): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT seq, id, conversation_id, author, body, sent_at FROM '.ConversationTables::MESSAGE.' WHERE author = ? ORDER BY seq', [$participant->value]);

        return array_map($this->message(...), $this->naming($participant, 'author', $rows));
    }

    #[Override]
    public function forget(ParticipantId $participant): array
    {
        return $this->connection->transactional(function (Connection $connection) use ($participant): array {
            // Locked first, as in `append()`: a message being kept ends before the erasure, which then wipes it.
            $conversations = array_map($this->text(...), $connection->fetchFirstColumn('SELECT conversation_id FROM '.ConversationTables::PARTICIPANT.' WHERE participant = ?'.$this->locking(), [$participant->value]));
            $this->forgetSubjects($connection, $participant, $conversations);
            $messages = $connection->executeStatement('UPDATE '.ConversationTables::MESSAGE.' SET author = NULL, body = NULL, body_key = NULL WHERE author = ?', [$participant->value]);
            $participations = $connection->executeStatement('DELETE FROM '.ConversationTables::PARTICIPANT.' WHERE participant = ?', [$participant->value]);
            $removed = 0;

            if ([] !== $conversations) {
                $connection->executeStatement('UPDATE '.ConversationTables::CONVERSATION.' SET direct_key = NULL WHERE id IN (?)', [$conversations], [ArrayParameterType::STRING]);
                $empty = array_map($this->text(...), $connection->fetchFirstColumn(
                    'SELECT c.id FROM '.ConversationTables::CONVERSATION.' c WHERE c.id IN (?) AND NOT EXISTS (SELECT 1 FROM '.ConversationTables::PARTICIPANT.' p WHERE p.conversation_id = c.id)',
                    [$conversations],
                    [ArrayParameterType::STRING],
                ));

                if ([] !== $empty) {
                    $connection->executeStatement('DELETE FROM '.ConversationTables::MESSAGE.' WHERE conversation_id IN (?)', [$empty], [ArrayParameterType::STRING]);
                    $removed = $connection->executeStatement('DELETE FROM '.ConversationTables::CONVERSATION.' WHERE id IN (?)', [$empty], [ArrayParameterType::STRING]);
                }
            }

            return ['messages' => $this->integer($messages), 'participations' => $this->integer($participations), 'conversations' => $this->integer($removed)];
        });
    }

    /**
     * The context a subject is sealed in: the row of its conversation.
     */
    public static function subjectContext(ConversationId $id): string
    {
        return 'phil_conversation.subject.'.$id->value;
    }

    /**
     * The context a body is sealed in: the row of its message.
     */
    public static function messageContext(MessageId $id): string
    {
        return 'phil_conversation.message.'.$id->value;
    }

    /**
     * The key of the direct conversation of two participants, the same whichever comes first.
     */
    public static function directKey(ParticipantId $one, ParticipantId $other): string
    {
        $pair = [$one->value, $other->value];
        sort($pair, \SORT_STRING);

        return hash('sha256', implode("\0", $pair));
    }

    /**
     * Wipes the subjects the participant wrote: those of the conversations whose first message is theirs, and of the
     * conversations of theirs that hold no message, whose author nothing tells.
     *
     * @param list<string> $conversations those the participant took part in
     */
    private function forgetSubjects(Connection $connection, ParticipantId $participant, array $conversations): void
    {
        $opened = $connection->fetchFirstColumn(
            'SELECT m.conversation_id FROM '.ConversationTables::MESSAGE.' m WHERE m.author = ? AND NOT EXISTS (SELECT 1 FROM '.ConversationTables::MESSAGE.' e WHERE e.conversation_id = m.conversation_id AND e.seq < m.seq)',
            [$participant->value],
        );
        $silent = $connection->fetchFirstColumn(
            'SELECT c.id FROM '.ConversationTables::CONVERSATION.' c WHERE c.id IN (?) AND NOT EXISTS (SELECT 1 FROM '.ConversationTables::MESSAGE.' m WHERE m.conversation_id = c.id)',
            [$conversations],
            [ArrayParameterType::STRING],
        );

        $connection->executeStatement('UPDATE '.ConversationTables::CONVERSATION.' SET subject = NULL, subject_key = NULL WHERE id IN (?)', [[...$opened, ...$silent]], [ArrayParameterType::STRING]);
    }

    /**
     * @return array{body?: string, body_key?: string}
     */
    private function sealed(Message $message): array
    {
        return null === $message->body
            ? []
            : ['body' => $this->sealer->seal($message->body, self::messageContext($message->id)), 'body_key' => $this->sealer->currentKey()];
    }

    /**
     * Inserts the message, numbers it, and moves the marks of its conversation and of its author up to it.
     *
     * @param array{body?: string, body_key?: string} $sealed
     */
    private function insert(Message $message, array $sealed): void
    {
        $this->connection->insert(ConversationTables::MESSAGE, $sealed + [
            'id' => $message->id->value,
            'conversation_id' => $message->conversation->value,
            'author' => $message->author?->value,
            'sent_at' => $message->sentAt,
        ], ['sent_at' => Types::DATETIME_UTC_IMMUTABLE]);
        $message->numbered($this->integer($this->connection->lastInsertId()));

        // Two messages written at once: the later sequence stays the last, whichever request saves first.
        $this->connection->executeStatement(
            'UPDATE '.ConversationTables::CONVERSATION.' SET last_sequence = ?, last_message_at = ? WHERE id = ? AND last_sequence < ?',
            [$message->sequence(), $message->sentAt, $message->conversation->value, $message->sequence()],
            [ParameterType::INTEGER, Types::DATETIME_UTC_IMMUTABLE, ParameterType::STRING, ParameterType::INTEGER],
        );

        if ($message->author instanceof ParticipantId) {
            $this->read($message->conversation, $message->author, $message->sequence());
        }
    }

    /**
     * What ends a query whose rows stay locked until the transaction ends; SQLite, which knows no such lock, writes
     * one transaction at a time.
     */
    private function locking(): string
    {
        return $this->connection->getDatabasePlatform() instanceof SQLitePlatform ? '' : ' FOR UPDATE';
    }

    /**
     * @return array{conversation_id: string, participant: string}
     */
    private function place(ConversationId $id, ParticipantId $participant): array
    {
        return ['conversation_id' => $id->value, 'participant' => $participant->value];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>> the rows whose column holds exactly the participant
     */
    private function naming(ParticipantId $participant, string $column, array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => $row[$column] === $participant->value));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function conversation(array $row): Conversation
    {
        $id = ConversationId::fromString($this->text($row['id']));
        $subject = null === $row['subject'] ? null : $this->sealer->open($this->text($row['subject']), self::subjectContext($id));

        return new Conversation(
            $id,
            Kind::from($this->text($row['kind'])),
            $subject,
            $this->instant($row['started_at']),
            $this->instant($row['last_message_at']),
            $this->integer($row['last_sequence']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function participationOf(array $row): Participation
    {
        return new Participation(
            ConversationId::fromString($this->text($row['conversation_id'])),
            ParticipantId::fromString($this->text($row['participant'])),
            $this->instant($row['joined_at']),
            $this->integer($row['read_up_to']),
            (bool) $this->connection->convertToPHPValue($row['muted'], Types::BOOLEAN),
            null === $row['left_at'] ? null : $this->instant($row['left_at']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function message(array $row): Message
    {
        $id = MessageId::fromString($this->text($row['id']));

        return new Message(
            $id,
            ConversationId::fromString($this->text($row['conversation_id'])),
            null === $row['author'] ? null : ParticipantId::fromString($this->text($row['author'])),
            null === $row['body'] ? null : $this->sealer->open($this->text($row['body']), self::messageContext($id)),
            $this->instant($row['sent_at']),
            $this->integer($row['seq']),
        );
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);
        \assert($instant instanceof DateTimeImmutable);

        return $instant;
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function text(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
