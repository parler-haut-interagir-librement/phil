<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Override;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Contract\Accessories;
use Phil\EquipmentRental\Exception\InvalidRental;
use UnexpectedValueException;

/**
 * The accessories of each resource in a table of the stockroom's connection, one row each.
 */
final readonly class DbalAccessories implements Accessories
{
    private Writer $writer;

    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
    ) {
        $this->writer = new Writer($connection);
    }

    /**
     * @throws Exception                when the database fails
     * @throws InvalidRental            when a row is not an accessory the library keeps
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function of(string $resource): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT resource, equipment, quantity, required FROM %s WHERE resource = ? ORDER BY position', $this->tables->accessories),
            [$resource],
        );
        $accessories = [];

        foreach ($rows as $row) {
            $row = new Row($row);

            if ($resource === $row->string('resource')) {
                $accessories[] = new Accessory($row->string('equipment'), $row->integer('quantity'), 1 === $row->integer('required'));
            }
        }

        return $accessories;
    }

    /**
     * @throws Exception when the database fails; nothing is then kept
     */
    #[Override]
    public function save(string $resource, array $accessories): void
    {
        $this->connection->transactional(function () use ($resource, $accessories): void {
            $this->connection->delete($this->tables->accessories, ['resource' => $resource]);
            $this->writer->add($this->tables->accessories, array_map(
                static fn (Accessory $accessory, int $position): array => [
                    'resource' => $resource,
                    'position' => $position,
                    'equipment' => $accessory->equipment,
                    'quantity' => $accessory->quantity,
                    'required' => (int) $accessory->required,
                ],
                $accessories,
                array_keys($accessories),
            ));
        });
    }
}
