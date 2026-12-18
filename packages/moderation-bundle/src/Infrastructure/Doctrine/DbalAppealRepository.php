<?php

declare(strict_types=1);

namespace Phil\ModerationBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\ModerationBundle\Domain\Contract\AppealRepository;
use Phil\ModerationBundle\Domain\Exception\InvalidModeration;
use Phil\ModerationBundle\Domain\Status\AppealOutcome;
use Phil\ModerationBundle\Domain\ValueObject\Appeal;
use Phil\ModerationBundle\Domain\ValueObject\MemberId;
use Phil\ModerationBundle\Domain\ValueObject\TargetReference;

/**
 * The appeals in `phil_moderation_appeal`, through DBAL. Its outcome is written only while it is still null, so that
 * two reviewers never both resolve one; a row that no longer reads is left out.
 */
final readonly class DbalAppealRepository implements AppealRepository
{
    private const string COLUMNS = 'id, decision_id, target_type, target_id, appellant, statement, filed_at, outcome, reviewer, reviewer_role, response, resolved_at';

    private Rows $rows;

    public function __construct(
        private Connection $connection,
    ) {
        $this->rows = new Rows($connection);
    }

    #[Override]
    public function add(Appeal $appeal): void
    {
        $this->connection->insert(ModerationTables::APPEALS, [
            'id' => $appeal->id,
            'decision_id' => $appeal->decisionId,
            'target_type' => $appeal->target->type,
            'target_id' => $appeal->target->id,
            'appellant' => $appeal->appellant->value,
            'statement' => $appeal->statement,
            'filed_at' => $appeal->filedAt,
        ], ['filed_at' => Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function resolve(Appeal $appeal): bool
    {
        return 1 === (int) $this->connection->executeStatement(
            'UPDATE '.ModerationTables::APPEALS.' SET outcome = ?, reviewer = ?, reviewer_role = ?, response = ?, resolved_at = ? WHERE id = ? AND outcome IS NULL',
            [$appeal->outcome?->value, $appeal->reviewer?->value, $appeal->reviewerRole, $appeal->response, $appeal->resolvedAt, $appeal->id],
            [4 => Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function find(string $id): ?Appeal
    {
        return $this->select('id = ?', [$id])[0] ?? null;
    }

    #[Override]
    public function forDecision(string $decisionId): ?Appeal
    {
        return $this->select('decision_id = ?', [$decisionId])[0] ?? null;
    }

    #[Override]
    public function open(int $limit, int $offset = 0, array $types = []): array
    {
        [$where, $parameters, $parameterTypes] = $this->openCondition($types);
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery(
            'SELECT '.self::COLUMNS.' FROM '.ModerationTables::APPEALS.' WHERE '.$where.' ORDER BY filed_at, id',
            $limit,
            $offset,
        );

        return $this->hydrateAll($this->connection->fetchAllAssociative($sql, $parameters, $parameterTypes));
    }

    #[Override]
    public function countOpen(array $types = []): int
    {
        [$where, $parameters, $parameterTypes] = $this->openCondition($types);

        return $this->rows->number(['count' => $this->connection->fetchOne(
            'SELECT COUNT(*) FROM '.ModerationTables::APPEALS.' WHERE '.$where,
            $parameters,
            $parameterTypes,
        )], 'count');
    }

    #[Override]
    public function filedBy(MemberId $appellant): array
    {
        return $this->select('appellant = ?', [$appellant->value], ' ORDER BY filed_at DESC, id DESC');
    }

    #[Override]
    public function erase(MemberId $appellant): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.ModerationTables::APPEALS.' WHERE appellant = ?', [$appellant->value]);
    }

    #[Override]
    public function forgetReviewer(MemberId $reviewer): int
    {
        return (int) $this->connection->executeStatement('UPDATE '.ModerationTables::APPEALS.' SET reviewer = NULL WHERE reviewer = ?', [$reviewer->value]);
    }

    /**
     * @param list<string> $types
     *
     * @return array{string, list<mixed>, list<ArrayParameterType>}
     */
    private function openCondition(array $types): array
    {
        return [] === $types
            ? ['outcome IS NULL', [], []]
            : ['outcome IS NULL AND target_type IN (?)', [$types], [ArrayParameterType::STRING]];
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<Appeal>
     */
    private function select(string $where, array $parameters, string $order = ''): array
    {
        return $this->hydrateAll($this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM '.ModerationTables::APPEALS.' WHERE '.$where.$order, $parameters));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Appeal>
     */
    private function hydrateAll(array $rows): array
    {
        return array_values(array_filter(array_map($this->hydrate(...), $rows)));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ?Appeal
    {
        $code = $this->rows->text($row, 'outcome');
        $outcome = null === $code ? null : AppealOutcome::tryFrom($code);

        if (null !== $code && !$outcome instanceof AppealOutcome) {
            return null;
        }

        try {
            return new Appeal(
                $this->rows->required($row, 'id'),
                $this->rows->required($row, 'decision_id'),
                TargetReference::of($this->rows->required($row, 'target_type'), $this->rows->required($row, 'target_id')),
                MemberId::of($this->rows->required($row, 'appellant')),
                $this->rows->text($row, 'statement'),
                $this->rows->moment($row, 'filed_at'),
                $outcome,
                MemberId::orNull($this->rows->text($row, 'reviewer')),
                $this->rows->text($row, 'reviewer_role'),
                $this->rows->text($row, 'response'),
                null === ($row['resolved_at'] ?? null) ? null : $this->rows->moment($row, 'resolved_at'),
            );
        } catch (InvalidModeration) {
            return null;
        }
    }
}
