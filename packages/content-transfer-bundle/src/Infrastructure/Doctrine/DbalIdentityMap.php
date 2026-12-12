<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\ItemRef;

/**
 * The identity map in the table `phil_content_transfer_identities`, keyed by source site, kind and identifier.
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

    #[Override]
    public function targetOf(string $origin, ItemRef $ref): ?string
    {
        $target = $this->connection->fetchOne('SELECT target_id FROM '.self::TABLE.' WHERE origin = ? AND kind = ? AND source_id = ?', [$origin, $ref->kind, $ref->id]);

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
        } catch (UniqueConstraintViolationException) {
            $this->connection->update(self::TABLE, ['target_id' => $targetId], $key);
        }
    }

    #[Override]
    public function forget(string $origin, ItemRef $ref): void
    {
        $this->connection->delete(self::TABLE, ['origin' => $origin, 'kind' => $ref->kind, 'source_id' => $ref->id]);
    }
}
