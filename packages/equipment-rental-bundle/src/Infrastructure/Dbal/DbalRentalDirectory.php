<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Override;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRentalBundle\Application\Contract\RentalDirectory;
use UnexpectedValueException;

/**
 * The lists of the rentals, the equipments and the kits, read from the same tables as the stores.
 */
final readonly class DbalRentalDirectory implements RentalDirectory
{
    /** The identifiers one query names at most. */
    private const int IDENTIFIERS = 500;

    private RentalReader $reader;

    /**
     * @param DateTimeZone $timezone that of the counter, in which the spans are given
     */
    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
        private DbalEquipments $equipments,
        private DbalKits $kits,
        DateTimeZone $timezone,
    ) {
        $this->reader = new RentalReader($connection, $tables, $timezone);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function ofHolder(string $holder, int $limit, int $offset = 0): array
    {
        return array_values(array_filter(
            $this->reader->where('holder = ?', [$holder], ['starts_at DESC', 'id DESC'], $limit, $offset),
            static fn (Rental $rental): bool => $holder === $rental->holder,
        ));
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function withStatus(RentalStatus $status, int $limit, int $offset = 0): array
    {
        return $this->reader->where('status = ?', [$status->value], ['starts_at DESC', 'id DESC'], $limit, $offset);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function toSettle(int $limit): array
    {
        return $this->reader->where('is_settled = 0 AND closed_at IS NOT NULL', [], ['closed_at', 'id'], $limit);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not an equipment the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function equipments(int $limit, int $offset = 0): array
    {
        return $this->equipments->page($limit, $offset);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a kit the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function kits(int $limit, int $offset = 0): array
    {
        return $this->kits->page($limit, $offset);
    }

    /**
     * @throws Exception                when the database fails
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function names(array $equipments): array
    {
        $names = [];

        foreach (array_chunk($equipments, self::IDENTIFIERS) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT id, name FROM %s WHERE id IN (?)', $this->tables->equipment), [$chunk], [ArrayParameterType::STRING]);

            foreach ($rows as $row) {
                $row = new Row($row);
                $names[$row->string('id')] = $row->string('name');
            }
        }

        return $names;
    }
}
