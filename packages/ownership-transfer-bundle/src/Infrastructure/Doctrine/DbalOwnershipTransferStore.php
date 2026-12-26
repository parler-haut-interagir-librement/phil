<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\OwnershipTransfer\Contract\OwnershipTransferStoreInterface;
use Phil\OwnershipTransfer\Exception\OwnershipTransferExceptionInterface;
use Phil\OwnershipTransfer\Exception\TransferPending;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Application\Exception\StoredTransferUnreadable;
use ValueError;

/**
 * The transfers in the table of {@see OwnershipTransferTables}, on any platform Doctrine DBAL supports.
 *
 * A pending offer fills `pending_resource`, whose unique index refuses a second pending offer on the same resource: of
 * two requests that offer it at once, the second gets `TransferPending`, as if it had read the first. The `INSERT` runs
 * in a transaction of its own, a savepoint when the application's is open, so that the refusal does not abort the
 * application's transaction on PostgreSQL. Transfers are read in the order they were offered: by instant, then by
 * identifier, a ULID that grows with time. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE`
 * on the table.
 */
final readonly class DbalOwnershipTransferStore implements OwnershipTransferStoreInterface
{
    private const string COLUMNS = 'id, resource_type, resource_id, from_member, to_member, kept_role, status, offered_at, expires_at, settled_at, settled_by, reason';

    private const string TABLE = OwnershipTransferTables::TRANSFERS;

    private const string ORDER = ' ORDER BY offered_at, id';

    private const array TYPES = [
        'offered_at' => Types::DATETIME_UTC_IMMUTABLE,
        'expires_at' => Types::DATETIME_UTC_IMMUTABLE,
        'settled_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $transfer): ?Transfer
    {
        return $this->one('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$transfer]);
    }

    /**
     * @throws TransferPending when another pending offer on the resource was saved first
     */
    #[Override]
    public function save(Transfer $transfer): void
    {
        $values = [
            'resource_type' => $transfer->resource->type,
            'resource_id' => $transfer->resource->id,
            'pending_resource' => Status::Pending === $transfer->status ? $transfer->resource->key() : null,
            'from_member' => $transfer->from,
            'to_member' => $transfer->to,
            'kept_role' => $transfer->keptRole,
            'status' => $transfer->status->value,
            'offered_at' => $transfer->offeredAt,
            'expires_at' => $transfer->expiresAt,
            'settled_at' => $transfer->settledAt,
            'settled_by' => $transfer->settledBy,
            'reason' => $transfer->reason,
        ];

        // MySQL counts the rows an UPDATE changes, not those it matches: whether the row exists is read apart.
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.self::TABLE.' WHERE id = ?', [$transfer->id])) {
            $this->connection->update(self::TABLE, $values, ['id' => $transfer->id], self::TYPES);

            return;
        }

        try {
            $this->connection->transactional(fn (): int|string => $this->connection->insert(self::TABLE, ['id' => $transfer->id, ...$values], self::TYPES));
        } catch (UniqueConstraintViolationException) {
            throw TransferPending::for($transfer->resource->key());
        }
    }

    #[Override]
    public function pendingFor(ResourceRef $resource): ?Transfer
    {
        return $this->one('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE pending_resource = ?', [$resource->key()]);
    }

    #[Override]
    public function pendingTo(string $member, int $limit): array
    {
        return $this->list('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE to_member = ? AND status = ?'.self::ORDER, [$member, Status::Pending->value], $limit);
    }

    #[Override]
    public function pendingFrom(string $member, int $limit): array
    {
        return $this->list('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE from_member = ? AND status = ?'.self::ORDER, [$member, Status::Pending->value], $limit);
    }

    #[Override]
    public function waitingTo(string $member, DateTimeImmutable $now, int $limit): array
    {
        return $this->waiting('to_member', $member, $now, $limit);
    }

    #[Override]
    public function waitingFrom(string $member, DateTimeImmutable $now, int $limit): array
    {
        return $this->waiting('from_member', $member, $now, $limit);
    }

    #[Override]
    public function pendingExpiredAt(DateTimeImmutable $now, int $limit): array
    {
        return $this->list(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE status = ? AND expires_at <= ? ORDER BY expires_at, id',
            [Status::Pending->value, $now],
            $limit,
            types: [1 => Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function historyOf(ResourceRef $resource, int $limit, int $offset): array
    {
        return $this->list('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE resource_type = ? AND resource_id = ?'.self::ORDER, [$resource->type, $resource->id], $limit, $offset);
    }

    #[Override]
    public function involving(string $member): array
    {
        return $this->list('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE from_member = ? OR to_member = ? OR settled_by = ?'.self::ORDER, [$member, $member, $member]);
    }

    #[Override]
    public function forgetResource(ResourceRef $resource): void
    {
        $this->connection->delete(self::TABLE, ['resource_type' => $resource->type, 'resource_id' => $resource->id]);
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->connection->transactional(function () use ($member): void {
            foreach (['from_member', 'to_member', 'settled_by'] as $column) {
                $this->connection->update(self::TABLE, [$column => null], [$column => $member]);
            }
        });
    }

    /**
     * @param 'from_member'|'to_member' $column
     *
     * @return list<Transfer>
     */
    private function waiting(string $column, string $member, DateTimeImmutable $now, int $limit): array
    {
        return $this->list(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE '.$column.' = ? AND status = ? AND expires_at > ?'.self::ORDER,
            [$member, Status::Pending->value, $now],
            $limit,
            types: [2 => Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    /**
     * @param list<mixed> $parameters
     */
    private function one(string $sql, array $parameters): ?Transfer
    {
        $row = $this->connection->fetchAssociative($sql, $parameters);

        return false === $row ? null : $this->transfer($row);
    }

    /**
     * @param list<mixed>                $parameters
     * @param array<int<0, max>, string> $types
     *
     * @return list<Transfer>
     */
    private function list(string $sql, array $parameters, ?int $limit = null, int $offset = 0, array $types = []): array
    {
        if (null !== $limit) {
            $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit, $offset);
        }

        return array_map($this->transfer(...), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws StoredTransferUnreadable when the row holds what the bundle never writes
     */
    private function transfer(array $row): Transfer
    {
        $id = \is_string($row['id']) ? $row['id'] : '';

        try {
            return new Transfer(
                $id,
                new ResourceRef($this->string($row['resource_type']), $this->string($row['resource_id'])),
                $this->nullable($row['from_member']),
                $this->nullable($row['to_member']),
                $this->nullable($row['kept_role']),
                Status::from($this->string($row['status'])),
                $this->instant($row['offered_at']) ?? throw new ValueError('An offer has an instant.'),
                $this->instant($row['expires_at']),
                $this->instant($row['settled_at']),
                $this->nullable($row['settled_by']),
                $this->nullable($row['reason']),
            );
        } catch (OwnershipTransferExceptionInterface|ConversionException|ValueError $exception) {
            throw StoredTransferUnreadable::row($id, $exception);
        }
    }

    private function instant(mixed $value): ?DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return $instant instanceof DateTimeImmutable ? $instant : null;
    }

    private function string(mixed $value): string
    {
        return \is_string($value) ? $value : throw new ValueError('A column holds text.');
    }

    private function nullable(mixed $value): ?string
    {
        return null === $value ? null : $this->string($value);
    }
}
