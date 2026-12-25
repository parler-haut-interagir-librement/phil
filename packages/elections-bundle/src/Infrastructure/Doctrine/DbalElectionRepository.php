<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use JsonException;
use Override;
use Phil\ElectionsBundle\Domain\Enum\CandidacyState;
use Phil\ElectionsBundle\Domain\Enum\DecisionKind;
use Phil\ElectionsBundle\Domain\Enum\DecisionRole;
use Phil\ElectionsBundle\Domain\Enum\ElectionPhase;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Identifier;
use Phil\ElectionsBundle\Domain\Model\Candidacy;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Domain\Repository\ElectionRepository;
use Phil\ElectionsBundle\Domain\ValueObject\Decision;
use Phil\ElectionsBundle\Domain\ValueObject\Schedule;
use Throwable;

/**
 * The elections in three tables of a DBAL connection. A write of an election is conditional on its revision — `… WHERE
 * id = ? AND revision = ?` — and raises it; candidacies and decisions are written in the same transaction as their
 * election, so that a candidacy racing the opening of the ballot is either on it or refused, and the journal holds what
 * was written. Nothing is cached between calls.
 */
final readonly class DbalElectionRepository implements ElectionRepository
{
    private const array ELECTION_TYPES = [
        'id' => Types::STRING,
        'scope' => Types::STRING,
        'title' => Types::STRING,
        'description' => Types::TEXT,
        'seats' => Types::INTEGER,
        'questions' => Types::TEXT,
        'anonymous' => Types::BOOLEAN,
        'phase' => Types::STRING,
        'poll_id' => Types::STRING,
        'primary_poll_id' => Types::STRING,
        'primary_skipped' => Types::BOOLEAN,
        'elected' => Types::TEXT,
        'acclaimed' => Types::BOOLEAN,
        'cancel_reason' => Types::TEXT,
        'nominations_open_at' => Types::DATETIME_UTC_IMMUTABLE,
        'nominations_close_at' => Types::DATETIME_UTC_IMMUTABLE,
        'voting_opens_at' => Types::DATETIME_UTC_IMMUTABLE,
        'voting_closes_at' => Types::DATETIME_UTC_IMMUTABLE,
        'primary_opens_at' => Types::DATETIME_UTC_IMMUTABLE,
        'finalists' => Types::INTEGER,
        'next_phase_at' => Types::DATETIME_UTC_IMMUTABLE,
        'created_by' => Types::STRING,
        'created_at' => Types::DATETIME_UTC_IMMUTABLE,
        'updated_at' => Types::DATETIME_UTC_IMMUTABLE,
        'revision' => Types::INTEGER,
    ];

    private const array CANDIDACY_TYPES = [
        'id' => Types::STRING,
        'election_id' => Types::STRING,
        'member' => Types::STRING,
        'name' => Types::STRING,
        'statement' => Types::TEXT,
        'answers' => Types::TEXT,
        'state' => Types::STRING,
        'reason' => Types::TEXT,
        'created_at' => Types::DATETIME_UTC_IMMUTABLE,
        'updated_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    private const array DECISION_TYPES = [
        'election_id' => Types::STRING,
        'revision' => Types::INTEGER,
        'line' => Types::INTEGER,
        'kind' => Types::STRING,
        'role' => Types::STRING,
        'actor' => Types::STRING,
        'candidacy_id' => Types::STRING,
        'note' => Types::TEXT,
        'decided_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $id): ?Election
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ElectionTables::ELECTIONS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->election($row);
    }

    #[Override]
    public function insert(Election $election): void
    {
        $this->connection->transactional(function (Connection $connection) use ($election): void {
            $connection->insert(ElectionTables::ELECTIONS, $this->electionColumns($election, $election->revision()), self::ELECTION_TYPES);
            $this->journal($election, $election->revision());
        });
        $election->decisionsSaved();
    }

    #[Override]
    public function update(Election $election): bool
    {
        return $this->withElection($election, static fn (): bool => true);
    }

    #[Override]
    public function remove(Election $election): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($election): void {
            $connection->delete(ElectionTables::DECISIONS, ['election_id' => $election->id()]);
            $connection->delete(ElectionTables::CANDIDACIES, ['election_id' => $election->id()]);
            $connection->delete(ElectionTables::ELECTIONS, ['id' => $election->id()]);
        });
    }

    #[Override]
    public function ofScope(string $scope, int $limit, int $offset): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery('SELECT * FROM '.ElectionTables::ELECTIONS.' WHERE scope = ? ORDER BY created_at DESC, id DESC', $limit, $offset);

        return array_map($this->election(...), $this->connection->fetchAllAssociative($sql, [$scope]));
    }

    #[Override]
    public function due(DateTimeImmutable $now, int $limit): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery('SELECT * FROM '.ElectionTables::ELECTIONS.' WHERE next_phase_at <= ? ORDER BY next_phase_at, id', $limit);

        return array_map($this->election(...), $this->connection->fetchAllAssociative($sql, [$now], [Types::DATETIME_UTC_IMMUTABLE]));
    }

    #[Override]
    public function candidacy(string $id): ?Candidacy
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ElectionTables::CANDIDACIES.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->candidacyOfRow($row);
    }

    #[Override]
    public function candidacyOf(string $electionId, string $member): ?Candidacy
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ElectionTables::CANDIDACIES.' WHERE election_id = ? AND member = ?', [$electionId, $member]);

        return false === $row ? null : $this->candidacyOfRow($row);
    }

    #[Override]
    public function candidacies(string $electionId): array
    {
        return array_map(
            $this->candidacyOfRow(...),
            $this->connection->fetchAllAssociative('SELECT * FROM '.ElectionTables::CANDIDACIES.' WHERE election_id = ? ORDER BY created_at, id', [$electionId]),
        );
    }

    #[Override]
    public function addCandidacy(Election $election, Candidacy $candidacy): bool
    {
        return $this->withElection($election, function () use ($candidacy): void {
            $this->connection->insert(ElectionTables::CANDIDACIES, $this->candidacyColumns($candidacy), self::CANDIDACY_TYPES);
        });
    }

    #[Override]
    public function updateCandidacies(Election $election, Candidacy ...$candidacies): bool
    {
        return $this->withElection($election, function () use ($candidacies): bool {
            foreach ($candidacies as $candidacy) {
                $columns = $this->candidacyColumns($candidacy);
                unset($columns['id'], $columns['election_id'], $columns['created_at']);

                if (1 !== $this->connection->update(ElectionTables::CANDIDACIES, $columns, ['id' => $candidacy->id()], self::CANDIDACY_TYPES)) {
                    return false;
                }
            }

            return true;
        });
    }

    #[Override]
    public function decisions(string $electionId): array
    {
        return array_map(
            $this->decision(...),
            $this->connection->fetchAllAssociative('SELECT * FROM '.ElectionTables::DECISIONS.' WHERE election_id = ? ORDER BY revision, line', [$electionId]),
        );
    }

    #[Override]
    public function createdBy(string $member, int $limit, ?string $after = null): array
    {
        return array_map($this->election(...), $this->ofMember('SELECT * FROM '.ElectionTables::ELECTIONS.' WHERE created_by = ? AND id > ? ORDER BY id', $member, $limit, $after));
    }

    #[Override]
    public function candidaciesOf(string $member, int $limit, ?string $after = null): array
    {
        return array_map($this->candidacyOfRow(...), $this->ofMember('SELECT * FROM '.ElectionTables::CANDIDACIES.' WHERE member = ? AND id > ? ORDER BY id', $member, $limit, $after));
    }

    #[Override]
    public function decidedBy(string $member, int $limit, ?string $after = null): array
    {
        return array_map(
            fn (array $row): string => $this->string($row['election_id']),
            $this->ofMember('SELECT DISTINCT election_id FROM '.ElectionTables::DECISIONS.' WHERE actor = ? AND election_id > ? ORDER BY election_id', $member, $limit, $after),
        );
    }

    #[Override]
    public function forget(string $member, string $standIn, string $standInName): int
    {
        return $this->connection->transactional(function (Connection $connection) use ($member, $standIn, $standInName): int {
            $connection->executeStatement(
                'UPDATE '.ElectionTables::ELECTIONS.' SET revision = revision + 1 WHERE id IN (SELECT election_id FROM '.ElectionTables::CANDIDACIES.' WHERE member = ?)',
                [$member],
            );
            $elections = $connection->executeStatement(
                'UPDATE '.ElectionTables::ELECTIONS.' SET created_by = ?, revision = revision + 1 WHERE created_by = ?',
                [$standIn, $member],
            );
            $candidacies = $connection->fetchFirstColumn('SELECT id FROM '.ElectionTables::CANDIDACIES.' WHERE member = ?', [$member]);

            foreach ($candidacies as $id) {
                $connection->update(
                    ElectionTables::CANDIDACIES,
                    ['member' => Identifier::candidateStandIn($standIn, $this->string($id)), 'name' => $standInName, 'statement' => null, 'answers' => '{}'],
                    ['id' => $id],
                );
            }

            $connection->executeStatement('UPDATE '.ElectionTables::DECISIONS.' SET actor = ? WHERE actor = ?', [$standIn, $member]);

            return (int) $elections + \count($candidacies);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ofMember(string $sql, string $member, int $limit, ?string $after): array
    {
        return $this->connection->fetchAllAssociative($this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit), [$member, $after ?? '']);
    }

    /**
     * Writes the election, conditional on its revision, then what goes with it, in one transaction; nothing is
     * written when the election changed, or when the other write refuses.
     *
     * @param callable(): (bool|void) $with
     */
    private function withElection(Election $election, callable $with): bool
    {
        $this->connection->beginTransaction();

        try {
            if (!$this->write($election) || false === $with()) {
                $this->connection->rollBack();

                return false;
            }

            $this->journal($election, $election->revision() + 1);
            $this->connection->commit();
        } catch (UniqueConstraintViolationException) {
            $this->connection->rollBack();

            return false;
        } catch (Throwable $throwable) {
            $this->connection->rollBack();

            throw $throwable;
        }

        $election->decisionsSaved();
        $election->revisionSaved();

        return true;
    }

    /**
     * Adds the decisions the election recorded to its journal, under the revision the write gives it.
     */
    private function journal(Election $election, int $revision): void
    {
        foreach ($election->pendingDecisions() as $line => $decision) {
            $this->connection->insert(ElectionTables::DECISIONS, [
                'election_id' => $election->id(),
                'revision' => $revision,
                'line' => $line,
                'kind' => $decision->kind->value,
                'role' => $decision->role->value,
                'actor' => $decision->actor,
                'candidacy_id' => $decision->candidacyId,
                'note' => $decision->note,
                'decided_at' => $decision->decidedAt,
            ], self::DECISION_TYPES);
        }
    }

    private function write(Election $election): bool
    {
        $columns = $this->electionColumns($election, $election->revision() + 1);
        unset($columns['id'], $columns['scope'], $columns['anonymous'], $columns['created_at']);

        return 1 === $this->connection->update(
            ElectionTables::ELECTIONS,
            $columns,
            ['id' => $election->id(), 'revision' => $election->revision()],
            self::ELECTION_TYPES,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function electionColumns(Election $election, int $revision): array
    {
        $schedule = $election->schedule();

        return [
            'id' => $election->id(),
            'scope' => $election->scope(),
            'title' => $election->title(),
            'description' => $election->description(),
            'seats' => $election->seats(),
            'questions' => $this->encode($election->questions()),
            'anonymous' => $election->isAnonymous(),
            'phase' => $election->phase()->value,
            'poll_id' => $election->pollId(),
            'primary_poll_id' => $election->primaryPollId(),
            'primary_skipped' => $election->isPrimarySkipped(),
            'elected' => $this->encode($election->elected()),
            'acclaimed' => $election->isAcclaimed(),
            'cancel_reason' => $election->cancelReason(),
            'nominations_open_at' => $schedule->nominationsOpenAt,
            'nominations_close_at' => $schedule->nominationsCloseAt,
            'voting_opens_at' => $schedule->votingOpensAt,
            'voting_closes_at' => $schedule->votingClosesAt,
            'primary_opens_at' => $schedule->primaryOpensAt,
            'finalists' => $schedule->finalists,
            'next_phase_at' => $election->nextPhaseAt(),
            'created_by' => $election->createdBy(),
            'created_at' => $election->createdAt(),
            'updated_at' => $election->updatedAt(),
            'revision' => $revision,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function candidacyColumns(Candidacy $candidacy): array
    {
        return [
            'id' => $candidacy->id(),
            'election_id' => $candidacy->electionId(),
            'member' => $candidacy->member(),
            'name' => $candidacy->name(),
            'statement' => $candidacy->statement(),
            'answers' => $this->encode((object) $candidacy->answers()),
            'state' => $candidacy->state()->value,
            'reason' => $candidacy->reason(),
            'created_at' => $candidacy->createdAt(),
            'updated_at' => $candidacy->updatedAt(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function election(array $row): Election
    {
        return Election::restore(
            $this->string($row['id']),
            $this->string($row['scope']),
            $this->string($row['title']),
            $this->nullableString($row['description']),
            $this->int($row['seats']),
            Schedule::of(
                $this->instant($row['nominations_open_at']),
                $this->instant($row['nominations_close_at']),
                $this->instant($row['voting_opens_at']),
                $this->instant($row['voting_closes_at']),
                null === $row['primary_opens_at'] ? null : $this->instant($row['primary_opens_at']),
                null === $row['finalists'] ? null : $this->int($row['finalists']),
            ),
            $this->strings($this->decode($row['questions'])),
            $this->boolean($row['anonymous']),
            $this->string($row['created_by']),
            $this->instant($row['created_at']),
            ElectionPhase::from($this->string($row['phase'])),
            $this->nullableString($row['poll_id']),
            $this->nullableString($row['primary_poll_id']),
            $this->boolean($row['primary_skipped']),
            $this->strings($this->decode($row['elected'])),
            $this->boolean($row['acclaimed']),
            $this->nullableString($row['cancel_reason']),
            $this->instant($row['updated_at']),
            $this->int($row['revision']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function candidacyOfRow(array $row): Candidacy
    {
        $answers = [];

        foreach ($this->decode($row['answers']) as $position => $answer) {
            $answers[(int) $position] = $this->string($answer);
        }

        return Candidacy::restore(
            $this->string($row['id']),
            $this->string($row['election_id']),
            $this->string($row['member']),
            $this->string($row['name']),
            $this->nullableString($row['statement']),
            $this->instant($row['created_at']),
            $answers,
            CandidacyState::from($this->string($row['state'])),
            $this->nullableString($row['reason']),
            $this->instant($row['updated_at']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function decision(array $row): Decision
    {
        return new Decision(
            DecisionKind::from($this->string($row['kind'])),
            DecisionRole::from($this->string($row['role'])),
            $this->nullableString($row['actor']),
            $this->instant($row['decided_at']),
            $this->nullableString($row['candidacy_id']),
            $this->nullableString($row['note']),
        );
    }

    private function instant(mixed $value): DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return $instant instanceof DateTimeImmutable ? $instant : throw InvalidElection::because('A stored instant is not one.');
    }

    private function boolean(mixed $value): bool
    {
        return true === $this->connection->convertToPHPValue($value, Types::BOOLEAN);
    }

    /**
     * @param list<string>|object $value
     */
    private function encode(array|object $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(mixed $value): array
    {
        try {
            $decoded = json_decode($this->string($value), true, 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $decoded = null;
        }

        return \is_array($decoded) ? $decoded : throw InvalidElection::because('A stored list is not JSON.');
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<string>
     */
    private function strings(array $values): array
    {
        return array_values(array_map($this->string(...), $values));
    }

    private function string(mixed $value): string
    {
        return match (true) {
            \is_string($value) => $value,
            \is_int($value) => (string) $value,
            default => throw InvalidElection::because('A stored column holds a text.'),
        };
    }

    private function nullableString(mixed $value): ?string
    {
        return null === $value ? null : $this->string($value);
    }

    private function int(mixed $value): int
    {
        $int = filter_var($value, \FILTER_VALIDATE_INT);

        return \is_int($int) ? $int : throw InvalidElection::because('A stored column holds a whole number.');
    }
}
