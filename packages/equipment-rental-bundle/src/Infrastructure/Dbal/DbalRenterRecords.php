<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Override;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRentalBundle\Application\Contract\RenterRecords;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\Stockroom\Exception\InvalidStock;
use Phil\Stockroom\Identifier;
use UnexpectedValueException;

/**
 * Forgets the persons of the rentals, each rental under the lock of its equipments, so that a return written at the same
 * moment does not bring its person back.
 */
final readonly class DbalRenterRecords implements RenterRecords
{
    public function __construct(
        private Connection $connection,
        private RentalTables $tables,
        private DbalRentals $rentals,
    ) {
    }

    /**
     * @throws Exception when the database fails
     */
    #[Override]
    public function markForgotten(string $holder): void
    {
        if ($this->isHolder($holder)) {
            $this->connection->update($this->tables->rentals, ['forget_holder' => 1], ['holder' => $holder]);
        }
    }

    /**
     * @throws Exception                when the database fails
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function ready(int $limit): array
    {
        return $limit < 1 ? [] : array_map(static fn (array $row): string => new Row($row)->string('id'), array_values($this->connection->createQueryBuilder()
            ->select('id')
            ->from($this->tables->rentals)
            ->where('forget_holder = 1')
            ->andWhere('is_settled = 1')
            ->orderBy('id')
            ->setMaxResults($limit)
            ->fetchAllAssociative()));
    }

    /**
     * @throws Exception                when the database fails
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function waiting(string $holder): int
    {
        if (!$this->isHolder($holder)) {
            return 0;
        }

        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT COUNT(*) AS rentals FROM %s WHERE holder = ? AND forget_holder = 1', $this->tables->rentals), [$holder]);

        return new Row($rows[0] ?? [])->integer('rentals');
    }

    /**
     * @throws Exception                when the database fails; nothing is then forgotten
     * @throws UnexpectedValueException when a column is not of its type
     */
    #[Override]
    public function forget(string $rental): ?array
    {
        $known = $this->rentals->get($rental);

        return $known instanceof Rental ? $this->rentals->exclusively($known->selection()->equipments(), fn (): ?array => $this->redact($rental)) : null;
    }

    /**
     * @return ?list<string>
     */
    private function redact(string $id): ?array
    {
        $rental = $this->rentals->get($id);

        if (!$rental instanceof Rental || !$rental->isSettled()) {
            return null;
        }

        $forgotten = $this->connection->update(
            $this->tables->rentals,
            ['holder' => HolderErasure::ERASED, 'reference' => null, 'deposit_reference' => null, 'forget_holder' => 0],
            ['id' => $id, 'forget_holder' => 1],
        );

        if (0 === (int) $forgotten) {
            return null;
        }

        foreach ([$this->tables->handed, $this->tables->returned] as $table) {
            $this->connection->update($table, ['note' => null, 'photos' => '[]'], ['rental' => $id]);
        }

        $photos = [];

        foreach ([...$rental->handed, ...$rental->returned] as $piece) {
            array_push($photos, ...$piece->evidence->photos);
        }

        return $photos;
    }

    /**
     * MySQL and MariaDB read a value with a space at its end as the one without: another person's rentals would answer.
     */
    private function isHolder(string $holder): bool
    {
        try {
            Identifier::check($holder, 'holder of a rental');
        } catch (InvalidStock) {
            return false;
        }

        return true;
    }
}
