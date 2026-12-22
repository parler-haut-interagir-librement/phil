<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Shifts\Format\RosterFormat;
use Phil\Shifts\Format\ShiftFormat;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Roster\Roster;
use Phil\ShiftsBundle\Domain\Repository\PunchRepository;

/**
 * The punches through Doctrine DBAL, keyed by shift, volunteer and instant clocked in, so that a punch recorded twice at
 * once is stored once; the completions by shift, so that two runs at once dispatch a shift's once.
 */
final readonly class DbalPunchRepository implements PunchRepository
{
    private const int MAX = 2000;

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function add(Punch $punch, string $recordedBy): bool
    {
        try {
            $this->connection->insert(ShiftsTables::PUNCHES, [
                'shift_id' => $punch->shiftId,
                'volunteer' => $punch->volunteer,
                'clocked_in' => $punch->clockedIn,
                'clocked_out' => $punch->clockedOut,
                'recorded_by' => $recordedBy,
            ], ['clocked_in' => Types::DATETIME_UTC_IMMUTABLE, 'clocked_out' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function remove(string $shiftId, string $volunteer, DateTimeImmutable $clockedIn): bool
    {
        return 1 === $this->connection->delete(
            ShiftsTables::PUNCHES,
            ['shift_id' => $shiftId, 'volunteer' => $volunteer, 'clocked_in' => $clockedIn],
            [Types::STRING, Types::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function ofVolunteer(string $volunteer): array
    {
        return $this->punches('volunteer = ?', $volunteer);
    }

    #[Override]
    public function ofShift(string $shiftId): array
    {
        return $this->punches('shift_id = ?', $shiftId);
    }

    #[Override]
    public function toComplete(DateTimeImmutable $after, DateTimeImmutable $until, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.definition, s.places FROM '.ShiftsTables::SHIFTS.' s WHERE s.ends_at > ? AND s.ends_at <= ?'
            .' AND NOT EXISTS (SELECT 1 FROM '.ShiftsTables::COMPLETIONS.' c WHERE c.shift_id = s.shift_id)'
            .' ORDER BY s.ends_at, s.shift_id LIMIT ?',
            [$after, $until, max(1, $limit)],
            [Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE, ParameterType::INTEGER],
        );

        return array_map(static fn (array $row): Roster => RosterFormat::fromArray(ShiftFormat::fromArray(Json::decode($row['definition'])), Json::decode($row['places'])), $rows);
    }

    #[Override]
    public function markCompleted(string $shiftId, DateTimeImmutable $at): bool
    {
        try {
            $this->connection->insert(ShiftsTables::COMPLETIONS, ['shift_id' => $shiftId, 'completed_at' => $at], ['completed_at' => Types::DATETIME_UTC_IMMUTABLE]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    #[Override]
    public function eraseVolunteer(string $volunteer): void
    {
        $this->connection->delete(ShiftsTables::PUNCHES, ['volunteer' => $volunteer]);
    }

    /**
     * @param literal-string $where
     *
     * @return list<Punch>
     */
    private function punches(string $where, string $value): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT shift_id, volunteer, clocked_in, clocked_out FROM '.ShiftsTables::PUNCHES.' WHERE '.$where.' ORDER BY clocked_in, volunteer, shift_id LIMIT '.self::MAX,
            [$value],
        );

        return array_map(fn (array $row): Punch => new Punch(
            Json::string($row['shift_id']),
            Json::string($row['volunteer']),
            Json::requiredInstant($this->connection, $row['clocked_in']),
            Json::requiredInstant($this->connection, $row['clocked_out']),
        ), $rows);
    }
}
