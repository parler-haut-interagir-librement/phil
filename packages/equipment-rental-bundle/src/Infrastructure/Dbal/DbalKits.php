<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Override;
use Phil\EquipmentRental\Contract\Kits;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\RentalLine;
use UnexpectedValueException;

/**
 * The kits in two tables of the stockroom's connection: one row each, and one per part.
 */
final readonly class DbalKits implements Kits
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
     * @throws InvalidRental            when the row is not a kit the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function get(string $id): ?Kit
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT id, name FROM %s WHERE id = ?', $this->tables->kits), [$id]);

        return array_find($this->kits($rows), static fn (Kit $kit): bool => $id === $kit->id);
    }

    /**
     * @throws Exception when the database fails; nothing is then kept
     */
    #[Override]
    public function save(Kit $kit): void
    {
        $this->connection->transactional(function () use ($kit): void {
            $this->writer->put($this->tables->kits, $kit->id, ['name' => $kit->name]);
            $this->connection->delete($this->tables->parts, ['kit' => $kit->id]);
            $this->writer->add($this->tables->parts, array_map(
                static fn (RentalLine $part, int $position): array => ['kit' => $kit->id, 'position' => $position, 'equipment' => $part->equipment, 'quantity' => $part->quantity],
                $kit->parts->lines,
                array_keys($kit->parts->lines),
            ));
        });
    }

    /**
     * @return list<Kit> by name
     *
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not a kit the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    public function page(int $limit, int $offset = 0): array
    {
        return $limit < 1 ? [] : $this->kits(array_values($this->connection->createQueryBuilder()
            ->select('id', 'name')
            ->from($this->tables->kits)
            ->orderBy('name')
            ->addOrderBy('id')
            ->setMaxResults($limit)
            ->setFirstResult(max(0, $offset))
            ->fetchAllAssociative()));
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Kit>
     */
    private function kits(array $rows): array
    {
        $rows = array_map(static fn (array $row): Row => new Row($row), $rows);
        $parts = [];

        foreach (array_chunk(array_map(static fn (Row $row): string => $row->string('id'), $rows), self::IDENTIFIERS) as $chunk) {
            $found = $this->connection->fetchAllAssociative(
                \sprintf('SELECT kit, equipment, quantity FROM %s WHERE kit IN (?) ORDER BY kit, position', $this->tables->parts),
                [$chunk],
                [ArrayParameterType::STRING],
            );

            foreach ($found as $row) {
                $row = new Row($row);
                $parts[$row->string('kit')][] = new RentalLine($row->string('equipment'), $row->integer('quantity'));
            }
        }

        return array_map(static fn (Row $row): Kit => new Kit($row->string('id'), $row->string('name'), $parts[$row->string('id')] ?? []), $rows);
    }
}
