<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Doctrine;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\TimezoneDisplay\ReportedTimeZone;
use Phil\TimezoneDisplayBundle\Application\Contract\AccountTimeZoneStoreInterface;

/**
 * The accounts' zones in the table of {@see TimezoneDisplayTables}, on any platform Doctrine DBAL supports.
 *
 * A zone is read back as the browser's would be, by {@see ReportedTimeZone}: a name the tz database no longer knows
 * reads as no zone, and the offer comes again. A write inserts the account's row, and updates it when the primary key
 * says it exists, even when two requests write the first row at once; the `INSERT` runs in a transaction of its own, a
 * savepoint when the application's is open, so that the refusal does not abort the application's transaction on
 * PostgreSQL. Writes are rare — an answer to the offer —, reads are not. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the table.
 */
final readonly class DbalAccountTimeZoneStore implements AccountTimeZoneStoreInterface
{
    private const string TABLE = TimezoneDisplayTables::ACCOUNTS;

    private const array TYPES = ['declined' => Types::BOOLEAN];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function zoneOf(string $account): ?DateTimeZone
    {
        $zone = $this->connection->fetchOne('SELECT time_zone FROM '.self::TABLE.' WHERE account = ?', [$account]);

        return \is_string($zone) ? ReportedTimeZone::parse($zone) : null;
    }

    #[Override]
    public function hasDeclined(string $account): bool
    {
        // No row reads as false, as does the 0, "0" or false each driver gives for a boolean column.
        return (bool) $this->connection->fetchOne('SELECT declined FROM '.self::TABLE.' WHERE account = ?', [$account]);
    }

    #[Override]
    public function save(string $account, DateTimeZone $zone): void
    {
        $this->write($account, ['time_zone' => $zone->getName(), 'declined' => false]);
    }

    #[Override]
    public function decline(string $account): void
    {
        $this->write($account, ['declined' => true]);
    }

    #[Override]
    public function forget(string $account): void
    {
        $this->connection->delete(self::TABLE, ['account' => $account]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function write(string $account, array $values): void
    {
        try {
            $this->connection->transactional(fn (): int|string => $this->connection->insert(self::TABLE, ['account' => $account, ...$values], self::TYPES));
        } catch (UniqueConstraintViolationException) {
            $this->connection->update(self::TABLE, $values, ['account' => $account], self::TYPES);
        }
    }
}
