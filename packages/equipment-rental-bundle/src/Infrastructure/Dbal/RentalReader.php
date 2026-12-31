<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Settlement;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use UnexpectedValueException;

/**
 * Builds the rentals again from their four tables: one query for the rentals, then one per table for all of them.
 *
 * @internal
 */
final readonly class RentalReader
{
    /** The rentals whose lines and pieces one query reads at most. */
    private const int RENTALS = 500;

    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
        private DateTimeZone $timezone,
    ) {
    }

    /**
     * @param string           $where      the condition, with `?` for each value; never a value itself
     * @param list<int|string> $parameters
     * @param list<string>     $order      the columns to sort by
     *
     * @return list<Rental>
     *
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a rental the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    public function where(string $where, array $parameters, array $order = ['id'], ?int $limit = null, int $offset = 0): array
    {
        if (null !== $limit && $limit < 1) {
            return [];
        }

        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->rentals)
            ->where($where)
            ->setParameters($parameters, Writer::types($parameters))
            ->setMaxResults($limit)
            ->setFirstResult(max(0, $offset));

        foreach ($order as $column) {
            $query->addOrderBy($column);
        }

        return $this->rentals(array_values($query->fetchAllAssociative()));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Rental>
     */
    private function rentals(array $rows): array
    {
        $rentals = [];

        foreach (array_chunk($rows, self::RENTALS) as $chunk) {
            $chunk = array_map(static fn (array $row): Row => new Row($row), $chunk);
            $ids = array_map(static fn (Row $row): string => $row->string('id'), $chunk);
            $lines = $this->children($this->tables->lines, $ids);
            $handed = $this->children($this->tables->handed, $ids);
            $returned = $this->children($this->tables->returned, $ids);

            foreach ($chunk as $row) {
                $id = $row->string('id');
                $rentals[] = $this->rental($row, $lines[$id] ?? [], $handed[$id] ?? [], $returned[$id] ?? []);
            }
        }

        return $rentals;
    }

    /**
     * @param list<string> $rentals
     *
     * @return array<array-key, list<Row>> by rental, in their order
     */
    private function children(string $table, array $rentals): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT * FROM %s WHERE rental IN (?) ORDER BY rental, position', $table),
            [$rentals],
            [ArrayParameterType::STRING],
        );
        $children = [];

        foreach ($rows as $row) {
            $row = new Row($row);
            $children[$row->string('rental')][] = $row;
        }

        return $children;
    }

    /**
     * @param list<Row> $lines
     * @param list<Row> $handed
     * @param list<Row> $returned
     */
    private function rental(Row $row, array $lines, array $handed, array $returned): Rental
    {
        $currency = $row->currency();
        $deposit = $row->money('settled_deposit', $currency);

        return new Rental(
            $row->string('id'),
            $row->string('holder'),
            Interval::ofTimestamps($row->integer('starts_at'), $row->integer('ends_at'), $this->timezone),
            array_map(static fn (Row $line): RentedLine => new RentedLine(
                $line->string('equipment'),
                $line->integer('quantity'),
                $line->money('deposit', $currency),
                $line->lateFee($currency),
            ), $lines),
            RentalStatus::tryFrom($row->string('status')) ?? throw new UnexpectedValueException('The status of a rental is not one.'),
            $row->moment('created_at') ?? throw new UnexpectedValueException('A rental has no creation date.'),
            $row->moment('hold_expires_at'),
            $row->optional('reference'),
            $row->optional('deposit_reference'),
            $row->moment('handed_over_at'),
            array_map(static fn (Row $piece): HandedPiece => new HandedPiece(
                $piece->string('equipment'),
                $piece->string('item'),
                $piece->integer('quantity'),
                $piece->evidence(),
            ), $handed),
            array_map(static fn (Row $piece): ReturnedPiece => new ReturnedPiece(
                $piece->string('equipment'),
                $piece->string('item'),
                $piece->integer('quantity'),
                PieceCondition::tryFrom($piece->string('item_condition')) ?? throw new UnexpectedValueException('The condition of a piece returned is not one.'),
                $piece->moment('returned_at') ?? throw new UnexpectedValueException('A piece returned has no date.'),
                $piece->evidence(),
            ), $returned),
            $row->moment('closed_at'),
            $deposit instanceof Money ? new Settlement(
                $deposit,
                $row->money('settled_late_fee', $currency) ?? throw new UnexpectedValueException('A settlement has no late fee.'),
                $row->money('settled_damages', $currency) ?? throw new UnexpectedValueException('A settlement has no damages.'),
                1 === $row->integer('settled_collected'),
            ) : null,
        );
    }
}
