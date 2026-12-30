<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Override;
use Phil\ConventionBundle\Domain\Contract\ProgrammeStore;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Room;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Domain\ValueObject\SignUp;
use Phil\ConventionBundle\Domain\ValueObject\Slot;
use Phil\Reservation\Interval;
use UnexpectedValueException;

/**
 * The programme in the tables of `ProgrammeTables`, through Doctrine DBAL.
 *
 * The lists of rooms, slots and sessions are sorted in PHP, by the bytes of their names, so that every database gives
 * the same order whatever its collation.
 */
final readonly class DbalProgrammeStore implements ProgrammeStore
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $work());
    }

    #[Override]
    public function saveRoom(Room $room): void
    {
        $this->upsert(ProgrammeTables::ROOMS, $room->id, [
            'name' => $room->name,
            'table_count' => $room->tables,
            'venue' => $room->venue,
        ]);
    }

    #[Override]
    public function room(string $id): ?Room
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::ROOMS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->toRoom($row);
    }

    #[Override]
    public function rooms(): array
    {
        $rooms = array_map($this->toRoom(...), $this->connection->fetchAllAssociative('SELECT * FROM '.ProgrammeTables::ROOMS));
        usort($rooms, static fn (Room $a, Room $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);

        return $rooms;
    }

    #[Override]
    public function removeRoom(string $id): void
    {
        $this->connection->delete(ProgrammeTables::ROOMS, ['id' => $id]);
    }

    #[Override]
    public function saveSlot(Slot $slot): void
    {
        $this->upsert(ProgrammeTables::SLOTS, $slot->id, [
            'name' => $slot->name,
            'starts_at' => $slot->interval->from,
            'ends_at' => $slot->interval->until,
            'timezone' => $slot->interval->start->getTimezone()->getName(),
        ]);
    }

    #[Override]
    public function slot(string $id): ?Slot
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::SLOTS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->toSlot($row);
    }

    #[Override]
    public function slots(): array
    {
        $slots = array_map($this->toSlot(...), $this->connection->fetchAllAssociative('SELECT * FROM '.ProgrammeTables::SLOTS));
        usort($slots, static fn (Slot $a, Slot $b): int => [$a->interval->from, $a->name, $a->id] <=> [$b->interval->from, $b->name, $b->id]);

        return $slots;
    }

    #[Override]
    public function removeSlot(string $id): void
    {
        $this->connection->delete(ProgrammeTables::SLOTS, ['id' => $id]);
    }

    #[Override]
    public function saveSession(Session $session): void
    {
        $this->upsert(ProgrammeTables::SESSIONS, $session->id, [
            'title' => $session->title,
            'slot_id' => $session->slot,
            'room_id' => $session->room,
            'table_count' => $session->tables,
            'min_seats' => $session->minSeats,
            'max_seats' => $session->maxSeats,
            'language' => $session->language,
            'calendar_event' => $session->calendarEvent,
            'fee_minor_units' => $session->fee?->minorUnits,
            'fee_currency' => $session->fee?->currency,
            'source' => $session->source,
        ]);
    }

    #[Override]
    public function session(string $id): ?Session
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::SESSIONS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->toSession($row);
    }

    #[Override]
    public function sessions(): array
    {
        return $this->sessionsWhere();
    }

    #[Override]
    public function sessionsWhere(?string $room = null, ?string $slot = null): array
    {
        $query = $this->connection->createQueryBuilder()->select('*')->from(ProgrammeTables::SESSIONS);

        if (null !== $room) {
            $query->andWhere('room_id = :room')->setParameter('room', $room);
        }

        if (null !== $slot) {
            $query->andWhere('slot_id = :slot')->setParameter('slot', $slot);
        }

        $sessions = array_map($this->toSession(...), $query->fetchAllAssociative());
        usort($sessions, static fn (Session $a, Session $b): int => [$a->title, $a->id] <=> [$b->title, $b->id]);

        return $sessions;
    }

    #[Override]
    public function sessionFromSource(string $source): ?Session
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::SESSIONS.' WHERE source = ?', [$source]);

        return false === $row ? null : $this->toSession($row);
    }

    #[Override]
    public function removeSession(string $id): void
    {
        $this->connection->transactional(function () use ($id): void {
            $this->connection->delete(ProgrammeTables::SIGN_UPS, ['session_id' => $id]);
            $this->connection->delete(ProgrammeTables::SESSIONS, ['id' => $id]);
        });
    }

    #[Override]
    public function saveSignUp(SignUp $signUp): void
    {
        $this->upsert(ProgrammeTables::SIGN_UPS, $signUp->id, [
            'session_id' => $signUp->session,
            'person' => $signUp->person,
            'role' => $signUp->role->value,
            'table_number' => $signUp->table,
            'asked_table' => $signUp->asked,
            'signed_at' => $signUp->signedAt->format('Uu'),
            'paid_order' => $signUp->order,
        ]);
    }

    #[Override]
    public function signUp(string $id): ?SignUp
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.ProgrammeTables::SIGN_UPS.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->toSignUp($row);
    }

    #[Override]
    public function signUpsOf(string $session): array
    {
        return array_map($this->toSignUp(...), $this->connection->fetchAllAssociative('SELECT * FROM '.ProgrammeTables::SIGN_UPS.' WHERE session_id = ? ORDER BY signed_at, id', [$session]));
    }

    #[Override]
    public function signUpsOfPerson(string $person): array
    {
        return array_map($this->toSignUp(...), $this->connection->fetchAllAssociative('SELECT * FROM '.ProgrammeTables::SIGN_UPS.' WHERE person = ? ORDER BY signed_at, id', [$person]));
    }

    #[Override]
    public function signUpsOfOrder(string $order): array
    {
        return array_map($this->toSignUp(...), $this->connection->fetchAllAssociative('SELECT * FROM '.ProgrammeTables::SIGN_UPS.' WHERE paid_order = ? ORDER BY signed_at, id', [$order]));
    }

    #[Override]
    public function removeSignUp(string $id): void
    {
        $this->connection->delete(ProgrammeTables::SIGN_UPS, ['id' => $id]);
    }

    #[Override]
    public function recordRefund(string $id, string $order): bool
    {
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.ProgrammeTables::REFUNDS.' WHERE id = ?', [$id])) {
            return false;
        }

        $this->connection->insert(ProgrammeTables::REFUNDS, ['id' => $id, 'paid_order' => $order]);

        return true;
    }

    /**
     * @param array<string, int|string|null> $values
     */
    private function upsert(string $table, string $id, array $values): void
    {
        $this->connection->transactional(function () use ($table, $id, $values): void {
            if (false === $this->connection->fetchOne('SELECT 1 FROM '.$table.' WHERE id = ?', [$id])) {
                $this->connection->insert($table, ['id' => $id] + $values);
            } else {
                $this->connection->update($table, $values, ['id' => $id]);
            }
        });
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toRoom(array $row): Room
    {
        return new Room($this->string($row, 'id'), $this->string($row, 'name'), $this->int($row, 'table_count'), $this->nullableString($row, 'venue'));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toSlot(array $row): Slot
    {
        return new Slot($this->string($row, 'id'), $this->string($row, 'name'), Interval::ofTimestamps($this->int($row, 'starts_at'), $this->int($row, 'ends_at'), new DateTimeZone($this->string($row, 'timezone'))));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toSession(array $row): Session
    {
        return new Session(
            $this->string($row, 'id'),
            $this->string($row, 'title'),
            $this->string($row, 'slot_id'),
            $this->string($row, 'room_id'),
            $this->int($row, 'table_count'),
            $this->int($row, 'min_seats'),
            $this->int($row, 'max_seats'),
            $this->nullableString($row, 'language'),
            $this->nullableString($row, 'calendar_event'),
            null === ($row['fee_minor_units'] ?? null) ? null : new Fee($this->int($row, 'fee_minor_units'), $this->string($row, 'fee_currency')),
            $this->nullableString($row, 'source'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toSignUp(array $row): SignUp
    {
        $micro = $this->int($row, 'signed_at');
        $signedAt = DateTimeImmutable::createFromFormat('U.u', \sprintf('%d.%06d', intdiv($micro, 1_000_000), $micro % 1_000_000));

        if (false === $signedAt) {
            throw new UnexpectedValueException(\sprintf('The table "%s" holds a sign-up made at an unreadable moment.', ProgrammeTables::SIGN_UPS));
        }

        return new SignUp(
            $this->string($row, 'id'),
            $this->string($row, 'session_id'),
            $this->string($row, 'person'),
            Role::tryFrom($this->string($row, 'role')) ?? throw new UnexpectedValueException(\sprintf('The table "%s" holds a sign-up of an unknown role.', ProgrammeTables::SIGN_UPS)),
            null === $row['table_number'] ? null : $this->int($row, 'table_number'),
            null === $row['asked_table'] ? null : $this->int($row, 'asked_table'),
            $signedAt,
            $this->nullableString($row, 'paid_order'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function string(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw new UnexpectedValueException(\sprintf('The column "%s" holds no text.', $column));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function nullableString(array $row, string $column): ?string
    {
        return null === ($row[$column] ?? null) ? null : $this->string($row, $column);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function int(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        if (\is_int($value)) {
            return $value;
        }

        if (\is_string($value) && 1 === preg_match('/^-?\d{1,19}$/D', $value)) {
            return (int) $value;
        }

        throw new UnexpectedValueException(\sprintf('The column "%s" holds no whole number.', $column));
    }
}
