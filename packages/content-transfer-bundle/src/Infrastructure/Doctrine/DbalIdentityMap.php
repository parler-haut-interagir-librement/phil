<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransferBundle\Application\Exception\IdentityCollision;

/**
 * The identity map in the table `phil_content_transfer_identities`, keyed by source site, kind and identifier.
 *
 * An identifier is matched byte for byte, whatever the collation of the table: one created by 0.1 on MySQL or
 * MariaDB, under `utf8mb4_bin`, compares `42` and `42 ` as equal. A row the table hands out for another identifier is
 * treated as absent; an identifier such a table cannot hold beside another is refused, never written over it.
 *
 * Two imports of the same item at once both write its row: the second `INSERT`, refused by the primary key, becomes an
 * `UPDATE`. It runs in a transaction of its own, a savepoint inside the application's, so that the refusal does not
 * abort that transaction on PostgreSQL.
 */
final readonly class DbalIdentityMap implements IdentityMapInterface
{
    private const string TABLE = ContentTransferTables::IDENTITIES;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @phpstan-impure another import may have written the row since the last read
     */
    #[Override]
    public function targetOf(string $origin, ItemRef $ref): ?string
    {
        $rows = $this->connection->fetchAllKeyValue('SELECT source_id, target_id FROM '.self::TABLE.' WHERE origin = ? AND kind = ? AND source_id = ?', [$origin, $ref->kind, $ref->id]);
        $target = $rows[$ref->id] ?? null;

        return \is_string($target) ? $target : null;
    }

    #[Override]
    public function remember(string $origin, ItemRef $ref, string $targetId): void
    {
        $key = ['origin' => $origin, 'kind' => $ref->kind, 'source_id' => $ref->id];

        // MySQL counts the rows an UPDATE changes, not those it matches: whether the row exists is read apart.
        if (null !== $this->targetOf($origin, $ref)) {
            $this->connection->update(self::TABLE, ['target_id' => $targetId], $key);

            return;
        }

        try {
            $this->connection->transactional(fn (): int|string => $this->connection->insert(self::TABLE, [...$key, 'target_id' => $targetId]));
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            if (null === $this->targetOf($origin, $ref)) {
                throw IdentityCollision::of($origin, $ref, $uniqueConstraintViolationException);
            }

            $this->connection->update(self::TABLE, ['target_id' => $targetId], $key);
        }
    }

    #[Override]
    public function forget(string $origin, ItemRef $ref): void
    {
        // Under a padding collation the row found would be another identifier's: only the item's own is deleted.
        if (null !== $this->targetOf($origin, $ref)) {
            $this->connection->delete(self::TABLE, ['origin' => $origin, 'kind' => $ref->kind, 'source_id' => $ref->id]);
        }
    }
}
