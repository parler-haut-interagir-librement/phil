<?php

declare(strict_types=1);

namespace Phil\LtiBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Override;
use Phil\Lti\Contract\ScoreStore;
use Phil\Lti\Service\Ags\Score;

/**
 * The latest score of each learner on each line item, in a table: the score as AGS writes it, read again by the
 * library, and its moment in microseconds since the epoch for ordering.
 *
 * A score is kept by statements that each decide on their own, with no read before them: an update guarded by the
 * moment kept, else an insert, and when another write inserted the row first, the guarded update again. The moment of a
 * row only ever grows, on SQLite, MySQL, MariaDB and PostgreSQL alike, whatever the isolation level; the insert runs in
 * a transaction of its own, or a savepoint in the caller's, so that its refusal leaves a PostgreSQL transaction usable.
 */
final readonly class DbalScoreStore implements ScoreStore
{
    public function __construct(
        private Connection $connection,
        private LtiTables $tables,
    ) {
    }

    #[Override]
    public function latest(string $lineItemId, string $userId): ?Score
    {
        $payload = $this->connection->fetchOne(\sprintf('SELECT payload FROM %s WHERE line_item_id = ? AND user_id = ?', $this->tables->scores), [$lineItemId, $userId]);

        return \is_string($payload) ? self::read($payload) : null;
    }

    #[Override]
    public function record(string $lineItemId, Score $score): bool
    {
        $at = $this->moment($score->timestamp);
        $payload = json_encode($score->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);

        if ($this->replace($lineItemId, $score->userId, $payload, $at)) {
            return true;
        }

        try {
            $this->connection->transactional(function (Connection $connection) use ($lineItemId, $score, $payload, $at): void {
                $connection->insert($this->tables->scores, ['line_item_id' => $lineItemId, 'user_id' => $score->userId, 'payload' => $payload, 'scored_at' => $at]);
            });

            return true;
        } catch (UniqueConstraintViolationException) {
            // A score of the same learner was written since: it is compared again, as the first one was.
        }

        if ($this->replace($lineItemId, $score->userId, $payload, $at)) {
            return true;
        }

        // MySQL counts the rows it changes, not the rows it matches: a score written again as it is changes none.
        $kept = $this->connection->fetchFirstColumn(\sprintf('SELECT scored_at FROM %s WHERE line_item_id = ? AND user_id = ?', $this->tables->scores), [$lineItemId, $score->userId]);

        return \in_array($at, array_map(static fn (mixed $moment): int => Row::int(['scored_at' => $moment], 'scored_at'), $kept), true);
    }

    #[Override]
    public function scores(string $lineItemId, ?string $userId, int $limit, int $offset): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('payload')
            ->from($this->tables->scores)
            ->where('line_item_id = :item')
            ->setParameter('item', $lineItemId)
            ->orderBy('user_id')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        if (null !== $userId) {
            $query->andWhere('user_id = :user')->setParameter('user', $userId);
        }

        return array_map(static fn (mixed $payload): Score => self::read(\is_string($payload) ? $payload : ''), $query->executeQuery()->fetchFirstColumn());
    }

    /**
     * Brings back to `$now` the scores dated after `$latest`, kept before the platform refused a date too far ahead of
     * its clock: such a score makes every correction of the learner's score older than it until that moment. A row is
     * rewritten only while it still holds the moment read, so that a score written meanwhile stays.
     *
     * @return int the scores brought back
     */
    public function clampFuture(DateTimeImmutable $latest, DateTimeImmutable $now): int
    {
        $at = $this->moment($now);
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT line_item_id, user_id, payload, scored_at FROM %s WHERE scored_at > ?', $this->tables->scores),
            [$this->moment($latest)],
            [ParameterType::INTEGER],
        );
        $clamped = 0;

        foreach ($rows as $row) {
            $score = self::read(Row::string($row, 'payload'));
            $payload = json_encode(new Score($score->userId, $score->activityProgress, $score->gradingProgress, $now, $score->scoreGiven, $score->scoreMaximum, $score->comment)->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
            $updated = $this->connection->executeStatement(
                \sprintf('UPDATE %s SET payload = ?, scored_at = ? WHERE line_item_id = ? AND user_id = ? AND scored_at = ?', $this->tables->scores),
                [$payload, $at, Row::string($row, 'line_item_id'), Row::string($row, 'user_id'), Row::int($row, 'scored_at')],
                [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
            );

            if (0 < $updated) {
                ++$clamped;
            }
        }

        return $clamped;
    }

    /**
     * Replaces the score kept unless it is more recent, in one statement: the row is changed only when its moment is
     * not after the one given, so that no write ever replaces a score by an older one.
     *
     * @phpstan-impure
     */
    private function replace(string $lineItemId, string $userId, string $payload, int $at): bool
    {
        return 0 < $this->connection->executeStatement(
            \sprintf('UPDATE %s SET payload = ?, scored_at = ? WHERE line_item_id = ? AND user_id = ? AND scored_at <= ?', $this->tables->scores),
            [$payload, $at, $lineItemId, $userId, $at],
            [ParameterType::STRING, ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
        );
    }

    /**
     * The moment of a score in microseconds since the epoch, the order the table keeps.
     */
    private function moment(DateTimeImmutable $moment): int
    {
        return $moment->getTimestamp() * 1_000_000 + (int) $moment->format('u');
    }

    private static function read(string $payload): Score
    {
        $data = json_decode($payload, true, 8, \JSON_THROW_ON_ERROR);

        return Score::fromArray(\is_array($data) ? $data : []);
    }
}
