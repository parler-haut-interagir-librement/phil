<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\EquipmentRental\Contract\Equipments;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Exception\InvalidRental;
use UnexpectedValueException;

/**
 * The equipments in two tables of the stockroom's connection: one row each, and one per item. A unique index on the
 * item keeps a piece offered once, whatever two requests do at the same moment.
 */
final readonly class DbalEquipments implements Equipments
{
    /** The identifiers one query names at most. */
    private const int IDENTIFIERS = 500;

    private Writer $writer;

    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
    ) {
        $this->writer = new Writer($connection);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when the row is not an equipment the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function get(string $id): ?Equipment
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s WHERE id = ?', $this->tables->equipment), [$id]);

        // MySQL and MariaDB read a value with a space at its end as the one without.
        return array_find($this->equipments($rows), static fn (Equipment $equipment): bool => $id === $equipment->id);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when the row is not an equipment the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function ofItem(string $item): ?Equipment
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT equipment, item FROM %s WHERE item = ?', $this->tables->items), [$item]);

        if (false === $row) {
            return null;
        }

        $row = new Row($row);

        return $item === $row->string('item') ? $this->get($row->string('equipment')) : null;
    }

    /**
     * @throws Exception     when the database fails; nothing is then kept
     * @throws InvalidRental when an item belongs to another equipment, or another request added the equipment first
     */
    #[Override]
    public function save(Equipment $equipment): void
    {
        $lateFee = $equipment->lateFee;

        try {
            $this->connection->transactional(function () use ($equipment, $lateFee): void {
                $this->writer->put($this->tables->equipment, $equipment->id, [
                    'name' => $equipment->name,
                    'preparation_minutes' => $equipment->preparationMinutes,
                    'turnaround_minutes' => $equipment->turnaroundMinutes,
                    'set_aside' => $equipment->setAside,
                    'currency' => ($equipment->deposit->currency ?? $lateFee?->amount->currency)?->code,
                    'deposit' => $equipment->deposit?->minorUnits,
                    'late_amount' => $lateFee?->amount->minorUnits,
                    'late_every' => $lateFee?->everyMinutes,
                    'late_grace' => $lateFee?->graceMinutes,
                    'late_maximum' => $lateFee?->maximum?->minorUnits,
                ]);

                if ($equipment->items === ($this->items([$equipment->id])[$equipment->id] ?? [])) {
                    return;
                }

                $this->connection->delete($this->tables->items, ['equipment' => $equipment->id]);
                $this->writer->add($this->tables->items, array_map(
                    static fn (string $item, int $position): array => ['equipment' => $equipment->id, 'position' => $position, 'item' => $item],
                    $equipment->items,
                    array_keys($equipment->items),
                ));
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw new InvalidRental('One of the items belongs to another equipment, or the equipment was added in the meantime.', previous: $uniqueConstraintViolationException);
        }
    }

    /**
     * @return list<Equipment> by name
     *
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not an equipment the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    public function page(int $limit, int $offset = 0): array
    {
        return $limit < 1 ? [] : $this->equipments(array_values($this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->tables->equipment)
            ->orderBy('name')
            ->addOrderBy('id')
            ->setMaxResults($limit)
            ->setFirstResult(max(0, $offset))
            ->fetchAllAssociative()));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Equipment>
     */
    private function equipments(array $rows): array
    {
        $rows = array_map(static fn (array $row): Row => new Row($row), $rows);
        $items = $this->items(array_map(static fn (Row $row): string => $row->string('id'), $rows));

        return array_map(static function (Row $row) use ($items): Equipment {
            $id = $row->string('id');
            $currency = $row->currency();

            return new Equipment(
                $id,
                $row->string('name'),
                $items[$id] ?? [],
                $row->integer('preparation_minutes'),
                $row->integer('turnaround_minutes'),
                $row->integer('set_aside'),
                $row->money('deposit', $currency),
                $row->lateFee($currency),
            );
        }, $rows);
    }

    /**
     * @param list<string> $equipments
     *
     * @return array<array-key, list<string>> the items of each equipment, in the order they are taken
     */
    private function items(array $equipments): array
    {
        $items = [];

        foreach (array_chunk($equipments, self::IDENTIFIERS) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                \sprintf('SELECT equipment, item FROM %s WHERE equipment IN (?) ORDER BY equipment, position', $this->tables->items),
                [$chunk],
                [ArrayParameterType::STRING],
            );

            foreach ($rows as $row) {
                $row = new Row($row);
                $items[$row->string('equipment')][] = $row->string('item');
            }
        }

        return $items;
    }
}
