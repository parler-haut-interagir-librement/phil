<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Types\Types;
use JsonException;
use Override;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Exception\InvalidStoredMention;
use Phil\WebmentionBundle\Domain\Mention;
use Phil\WebmentionBundle\Domain\MentionStatus;

/**
 * The mentions in the table of MentionTables, through Doctrine DBAL, each in JSON and read back through
 * `Mention::fromArray()`, which checks it again. The pair and the target are searched by their SHA-256; the row found
 * is compared again with the addresses asked, so that a collision could never give another page's mention.
 *
 * The purge reads the discarded mentions received before the moment — none verified later could have been received
 * after it — and erases, in one transaction, those whose last verification is before it too.
 */
final readonly class DbalMentionStore implements MentionStore
{
    /**
     * The advisory lock of the queue on PostgreSQL, a number of this bundle's own.
     */
    private const int QUEUE_LOCK = 7_741_082_550_316_029;

    /**
     * The one on MySQL and MariaDB, whose names are those of the whole server.
     */
    private const string QUEUE_LOCK_NAME = "CONCAT('phil_webmention.', SUBSTRING(SHA2(DATABASE(), 256), 1, 40))";

    private const int QUEUE_LOCK_WAIT = 5;

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $id): ?Mention
    {
        $json = $this->connection->fetchOne('SELECT mention FROM '.MentionTables::MENTIONS.' WHERE id = ?', [$id]);

        return false === $json ? null : $this->mention($json);
    }

    #[Override]
    public function findPair(Url $source, Url $target): ?Mention
    {
        $json = $this->connection->fetchOne('SELECT mention FROM '.MentionTables::MENTIONS.' WHERE pair_hash = ?', [$this->pairHash($source, $target)]);
        $mention = false === $json ? null : $this->mention($json);

        return $mention instanceof Mention && $mention->source->equals($source) && $mention->target->equals($target) ? $mention : null;
    }

    #[Override]
    public function save(Mention $mention): void
    {
        $this->connection->transactional(function () use ($mention): void {
            // Not the count update() answers: MySQL counts the rows changed, 0 for a mention saved as it was.
            if (false === $this->locked($mention->id)) {
                $this->connection->insert(MentionTables::MENTIONS, ['id' => $mention->id, ...$this->row($mention)], ['received_at' => Types::DATETIME_IMMUTABLE]);
            } else {
                $this->update($mention);
            }
        });
    }

    #[Override]
    public function change(string $id, callable $change): ?Mention
    {
        return $this->connection->transactional(function () use ($id, $change): ?Mention {
            $json = $this->locked($id);

            if (false === $json) {
                return null;
            }

            $changed = $change($this->mention($json));
            $this->update($changed);

            return $changed;
        });
    }

    private function update(Mention $mention): void
    {
        $this->connection->update(MentionTables::MENTIONS, $this->row($mention), ['id' => $mention->id], ['received_at' => Types::DATETIME_IMMUTABLE]);
    }

    /**
     * The mention as stored now, its row locked until the end of the transaction; false when there is none. SQLite has no
     * FOR UPDATE: a write that reaches no row takes its lock on the database before the row is read.
     */
    private function locked(string $id): mixed
    {
        $sqlite = $this->connection->getDatabasePlatform() instanceof SQLitePlatform;

        if ($sqlite) {
            $this->connection->executeStatement('UPDATE '.MentionTables::MENTIONS.' SET id = id WHERE 0 = 1');
        }

        return $this->connection->fetchOne('SELECT mention FROM '.MentionTables::MENTIONS.' WHERE id = ?'.($sqlite ? '' : ' FOR UPDATE'), [$id]);
    }

    /**
     * @return array<string, mixed> the columns of the mention but its identifier
     */
    private function row(Mention $mention): array
    {
        return [
            'pair_hash' => $this->pairHash($mention->source, $mention->target),
            'target_hash' => hash('sha256', $mention->target->toString()),
            'status' => $mention->status->value,
            'due' => $mention->due ? 1 : 0,
            'received_at' => $mention->receivedAt,
            'mention' => json_encode($mention->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
            // A mention still due, saved by a moderator's decision, keeps its attempts.
            ...($mention->due ? [] : ['attempts' => 0, 'attempted_at' => null]),
        ];
    }

    #[Override]
    public function due(int $limit): array
    {
        return $this->mentions('SELECT mention FROM '.MentionTables::MENTIONS.' WHERE due = 1 ORDER BY COALESCE(attempted_at, received_at), attempts, received_at, id LIMIT '.$limit, []);
    }

    #[Override]
    public function attempt(string $id, DateTimeImmutable $now, DateTimeImmutable $expired): int
    {
        $started = $this->connection->executeStatement(
            'UPDATE '.MentionTables::MENTIONS.' SET attempts = attempts + 1, attempted_at = ? WHERE id = ? AND (attempted_at IS NULL OR attempted_at <= ?)',
            [$now, $id, $expired],
            [Types::DATETIME_IMMUTABLE, ParameterType::STRING, Types::DATETIME_IMMUTABLE],
        );
        $attempts = $this->connection->fetchOne('SELECT attempts FROM '.MentionTables::MENTIONS.' WHERE id = ?', [$id]);

        return match (true) {
            !is_numeric($attempts) => 1,
            0 === $started => 0,
            default => (int) $attempts,
        };
    }

    #[Override]
    public function countDue(): int
    {
        return \count($this->connection->fetchFirstColumn('SELECT id FROM '.MentionTables::MENTIONS.' WHERE due = 1'));
    }

    /**
     * The admissions come one at a time, under an advisory lock of the database: two at once would each count the
     * queue before the other's mention is committed. SQLite writes one statement at a time by itself. A lock MySQL does
     * not give in time refuses the mention, as a full queue does.
     */
    #[Override]
    public function admit(Mention $mention, int $maxDue): bool
    {
        $platform = $this->connection->getDatabasePlatform();

        if (!$platform instanceof AbstractMySQLPlatform) {
            return $this->connection->transactional(function () use ($platform, $mention, $maxDue): bool {
                if ($platform instanceof PostgreSQLPlatform) {
                    $this->connection->executeStatement('SELECT pg_advisory_xact_lock('.self::QUEUE_LOCK.')');
                }

                return $this->admitWhileThereIsRoom($mention, $maxDue);
            });
        }

        // A driver gives the number as an integer or as text.
        if (!\in_array($this->connection->fetchOne('SELECT GET_LOCK('.self::QUEUE_LOCK_NAME.', '.self::QUEUE_LOCK_WAIT.')'), [1, '1'], true)) {
            return false;
        }

        try {
            return $this->connection->transactional(fn (): bool => $this->admitWhileThereIsRoom($mention, $maxDue));
        } finally {
            $this->connection->fetchOne('SELECT RELEASE_LOCK('.self::QUEUE_LOCK_NAME.')');
        }
    }

    /**
     * The row is read again, locked, so that a decision or an erasure made since the mention was found stands. One
     * statement then checks the queue and writes: the count is a derived table, which MySQL and MariaDB
     * materialize before writing the same table.
     */
    private function admitWhileThereIsRoom(Mention $mention, int $maxDue): bool
    {
        $json = $this->locked($mention->id);
        $kept = false === $json ? null : $this->mention($json);

        if (true === $kept?->due) {
            return true;
        }

        $mention = $kept?->resent() ?? Mention::received($mention->id, $mention->source, $mention->target, $mention->receivedAt);
        $columns = $this->row($mention);
        $row = ['id' => $mention->id, ...$columns];
        $types = ['received_at' => Types::DATETIME_IMMUTABLE];
        $room = 'SELECT due_count FROM (SELECT COUNT(*) AS due_count FROM '.MentionTables::MENTIONS.' WHERE due = 1) queue';

        if ($kept instanceof Mention) {
            return 0 < $this->connection->executeStatement(
                'UPDATE '.MentionTables::MENTIONS.' SET '.implode(', ', array_map(static fn (string $column): string => $column.' = :'.$column, array_keys($columns))).' WHERE id = :id AND ('.$room.') < :max_due',
                [...$row, 'max_due' => $maxDue],
                [...$types, 'max_due' => ParameterType::INTEGER],
            );
        }

        return 0 < $this->connection->executeStatement(
            'INSERT INTO '.MentionTables::MENTIONS.' ('.implode(', ', array_keys($row)).') SELECT '.implode(', ', array_map(static fn (string $column): string => ':'.$column, array_keys($row))).' FROM ('.$room.') room WHERE room.due_count < :max_due',
            [...$row, 'max_due' => $maxDue],
            [...$types, 'max_due' => ParameterType::INTEGER],
        );
    }

    #[Override]
    public function forTarget(Url $target, array $statuses): array
    {
        $mentions = $this->mentions(
            'SELECT mention FROM '.MentionTables::MENTIONS.' WHERE target_hash = ? AND status IN (?) ORDER BY received_at, id',
            [hash('sha256', $target->toString()), array_map(static fn (MentionStatus $status): string => $status->value, $statuses)],
            [ParameterType::STRING, ArrayParameterType::STRING],
        );

        return array_values(array_filter($mentions, static fn (Mention $mention): bool => $mention->target->equals($target)));
    }

    #[Override]
    public function withStatus(MentionStatus $status, int $limit): array
    {
        return $this->mentions('SELECT mention FROM '.MentionTables::MENTIONS.' WHERE status = ? ORDER BY received_at, id LIMIT '.$limit, [$status->value]);
    }

    #[Override]
    public function after(?string $id, int $limit): array
    {
        return array_map($this->mention(...), $this->connection->fetchFirstColumn(
            'SELECT mention FROM '.MentionTables::MENTIONS.' WHERE id > ? ORDER BY id LIMIT '.$limit,
            [$id ?? ''],
        ));
    }

    #[Override]
    public function remove(string $id): ?Mention
    {
        return $this->connection->transactional(function () use ($id): ?Mention {
            $json = $this->locked($id);
            $this->connection->delete(MentionTables::MENTIONS, ['id' => $id]);

            try {
                return false === $json ? null : $this->mention($json);
            } catch (InvalidStoredMention|JsonException) {
                return null;
            }
        });
    }

    #[Override]
    public function purge(DateTimeImmutable $before): int
    {
        $discarded = $this->mentions(
            'SELECT mention FROM '.MentionTables::MENTIONS.' WHERE due = 0 AND status IN (?) AND received_at < ? ORDER BY received_at, id',
            [[MentionStatus::Rejected->value, MentionStatus::Gone->value], $before],
            [ArrayParameterType::STRING, Types::DATETIME_IMMUTABLE],
        );
        $ids = array_map(
            static fn (Mention $mention): string => $mention->id,
            array_filter($discarded, static fn (Mention $mention): bool => $mention->settledAt() < $before),
        );

        $this->connection->transactional(function () use ($ids): void {
            foreach ($ids as $id) {
                $this->connection->delete(MentionTables::MENTIONS, ['id' => $id]);
            }
        });

        return \count($ids);
    }

    private function pairHash(Url $source, Url $target): string
    {
        return hash('sha256', $source->toString()."\n".$target->toString());
    }

    /**
     * @param list<mixed>                                   $parameters
     * @param list<ParameterType|ArrayParameterType|string> $types
     *
     * @return list<Mention>
     */
    private function mentions(string $sql, array $parameters, array $types = []): array
    {
        return array_map($this->mention(...), $this->connection->fetchFirstColumn($sql, $parameters, $types));
    }

    private function mention(mixed $json): Mention
    {
        $values = \is_string($json) ? json_decode($json, true, flags: \JSON_THROW_ON_ERROR) : throw InvalidStoredMention::because('the row is not text.');

        return \is_array($values) ? Mention::fromArray($values) : throw InvalidStoredMention::because('the row is not a JSON object.');
    }
}
