<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use JsonException;
use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Application\Exception\StoredLodgingUnreadable;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;

/**
 * The events, stays and beds in the three tables of {@see LodgingTables}, on any platform Doctrine DBAL supports.
 *
 * A save is an `UPDATE`; when no row exists yet, an `INSERT`, and when a concurrent request inserted it first — the
 * primary key refuses the second —, the `UPDATE` again. The `INSERT` runs in a transaction of its own, a savepoint
 * when the application's is open, so that the refusal does not abort the application's transaction on PostgreSQL. The
 * role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the three tables.
 */
final readonly class DbalLodgingStore implements LodgingStore
{
    private const string STAY_COLUMNS = 'event, guest, arrival, departure, needs, roommates, preferences';

    private const string BED_COLUMNS = 'event, guest, room, bed, arrival, departure';

    private string $events;

    private string $stays;

    private string $beds;

    public function __construct(
        private Connection $connection,
        string $prefix = LodgingTables::DEFAULT_PREFIX,
    ) {
        $this->events = LodgingTables::events($prefix);
        $this->stays = LodgingTables::stays($prefix);
        $this->beds = LodgingTables::beds($prefix);
    }

    #[Override]
    public function saveEvent(LodgingEvent $event): void
    {
        $this->upsert($this->events, ['id' => $event->id], ['ends_on' => $event->endDate()]);
    }

    #[Override]
    public function event(string $id): ?LodgingEvent
    {
        $row = $this->connection->fetchAssociative('SELECT id, ends_on FROM '.$this->events.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->lodgingEvent($row);
    }

    #[Override]
    public function events(): array
    {
        return array_map($this->lodgingEvent(...), $this->connection->fetchAllAssociative('SELECT id, ends_on FROM '.$this->events.' ORDER BY id'));
    }

    #[Override]
    public function saveStay(Stay $stay): void
    {
        $this->upsert($this->stays, ['event' => $stay->event, 'guest' => $stay->guest], [
            'arrival' => $stay->dates->arrivalDate(),
            'departure' => $stay->dates->departureDate(),
            'needs' => implode(',', array_map(static fn (LodgingNeed $need): string => $need->value, $stay->needs)),
            'roommates' => json_encode($stay->roommates, \JSON_THROW_ON_ERROR),
            'preferences' => json_encode($stay->preferences, \JSON_THROW_ON_ERROR),
        ]);
    }

    #[Override]
    public function stay(string $event, string $guest): ?Stay
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::STAY_COLUMNS.' FROM '.$this->stays.' WHERE event = ? AND guest = ?', [$event, $guest]);

        return false === $row ? null : $this->stayRow($row);
    }

    #[Override]
    public function stays(string $event): array
    {
        return array_map($this->stayRow(...), $this->connection->fetchAllAssociative('SELECT '.self::STAY_COLUMNS.' FROM '.$this->stays.' WHERE event = ? ORDER BY guest', [$event]));
    }

    #[Override]
    public function removeStay(string $event, string $guest): void
    {
        $this->connection->transactional(function (Connection $connection) use ($event, $guest): void {
            $connection->delete($this->beds, ['event' => $event, 'guest' => $guest]);
            $connection->delete($this->stays, ['event' => $event, 'guest' => $guest]);
        });
    }

    #[Override]
    public function saveAssignment(BedAssignment $assignment): void
    {
        $this->upsert($this->beds, ['event' => $assignment->event, 'guest' => $assignment->guest], [
            'room' => $assignment->room,
            'bed' => $assignment->bed,
            'arrival' => $assignment->dates->arrivalDate(),
            'departure' => $assignment->dates->departureDate(),
        ]);
    }

    #[Override]
    public function assignment(string $event, string $guest): ?BedAssignment
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::BED_COLUMNS.' FROM '.$this->beds.' WHERE event = ? AND guest = ?', [$event, $guest]);

        return false === $row ? null : $this->bedRow($row);
    }

    #[Override]
    public function assignments(string $event): array
    {
        return array_map($this->bedRow(...), $this->connection->fetchAllAssociative('SELECT '.self::BED_COLUMNS.' FROM '.$this->beds.' WHERE event = ? ORDER BY guest', [$event]));
    }

    #[Override]
    public function removeAssignment(string $event, string $guest): void
    {
        $this->connection->delete($this->beds, ['event' => $event, 'guest' => $guest]);
    }

    #[Override]
    public function staysOf(string $guest): array
    {
        return array_map($this->stayRow(...), $this->connection->fetchAllAssociative('SELECT '.self::STAY_COLUMNS.' FROM '.$this->stays.' WHERE guest = ? ORDER BY event', [$guest]));
    }

    #[Override]
    public function assignmentsOf(string $guest): array
    {
        return array_map($this->bedRow(...), $this->connection->fetchAllAssociative('SELECT '.self::BED_COLUMNS.' FROM '.$this->beds.' WHERE guest = ? ORDER BY event', [$guest]));
    }

    #[Override]
    public function forget(string $guest): void
    {
        $this->connection->transactional(function (Connection $connection) use ($guest): void {
            $connection->delete($this->beds, ['guest' => $guest]);
            $connection->delete($this->stays, ['guest' => $guest]);
        });
    }

    #[Override]
    public function purge(string $event): void
    {
        $this->connection->transactional(function (Connection $connection) use ($event): void {
            $connection->delete($this->beds, ['event' => $event]);
            $connection->delete($this->stays, ['event' => $event]);
            $connection->delete($this->events, ['id' => $event]);
        });
    }

    /**
     * @param array<string, string> $key
     * @param array<string, string> $values
     */
    private function upsert(string $table, array $key, array $values): void
    {
        if ($this->connection->update($table, $values, $key) > 0) {
            return;
        }

        try {
            // A savepoint inside the application's transaction, which PostgreSQL would abort on the refused INSERT.
            $this->connection->transactional(static fn (Connection $connection): int|string => $connection->insert($table, $key + $values));
        } catch (UniqueConstraintViolationException) {
            // A concurrent save inserted the row first, or the row already held these very values.
            $this->connection->update($table, $values, $key);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function lodgingEvent(array $row): LodgingEvent
    {
        try {
            return new LodgingEvent($this->text($row['id'] ?? null), $this->date($row['ends_on'] ?? null, $this->events, 'ends_on'));
        } catch (InvalidLodging) {
            throw StoredLodgingUnreadable::row($this->events);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stayRow(array $row): Stay
    {
        $needs = [];

        foreach (array_filter(explode(',', $this->text($row['needs'] ?? null)), static fn (string $code): bool => '' !== $code) as $code) {
            $needs[] = LodgingNeed::tryFrom($code) ?? throw StoredLodgingUnreadable::column($this->stays, 'needs');
        }

        try {
            return new Stay(
                $this->text($row['event'] ?? null),
                $this->text($row['guest'] ?? null),
                StayDates::of($this->date($row['arrival'] ?? null, $this->stays, 'arrival'), $this->date($row['departure'] ?? null, $this->stays, 'departure')),
                $needs,
                $this->list($row['roommates'] ?? null, 'roommates'),
                $this->list($row['preferences'] ?? null, 'preferences'),
            );
        } catch (InvalidLodging) {
            throw StoredLodgingUnreadable::row($this->stays);
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function bedRow(array $row): BedAssignment
    {
        try {
            return new BedAssignment(
                $this->text($row['event'] ?? null),
                $this->text($row['guest'] ?? null),
                $this->text($row['room'] ?? null),
                $this->text($row['bed'] ?? null),
                StayDates::of($this->date($row['arrival'] ?? null, $this->beds, 'arrival'), $this->date($row['departure'] ?? null, $this->beds, 'departure')),
            );
        } catch (InvalidLodging) {
            throw StoredLodgingUnreadable::row($this->beds);
        }
    }

    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /**
     * A date column read back as `YYYY-MM-DD`; some drivers add a time.
     */
    private function date(mixed $value, string $table, string $column): string
    {
        if (!\is_string($value) || \strlen($value) < 10) {
            throw StoredLodgingUnreadable::column($table, $column);
        }

        return substr($value, 0, 10);
    }

    /**
     * @return list<string>
     */
    private function list(mixed $value, string $column): array
    {
        try {
            $list = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $list = null;
        }

        if (!\is_array($list) || !array_is_list($list)) {
            throw StoredLodgingUnreadable::column($this->stays, $column);
        }

        $strings = [];

        foreach ($list as $item) {
            $strings[] = \is_string($item) ? $item : throw StoredLodgingUnreadable::column($this->stays, $column);
        }

        return $strings;
    }
}
