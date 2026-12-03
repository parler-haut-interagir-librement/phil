<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Infrastructure\KeyManagement;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Symfony\Component\KeyManagement\Bridge\DoctrineDbal\DataKeyStore;

/**
 * The data keys of each tenant in Symfony's DBAL data key store, and their destruction.
 *
 * Destroying the data keys of a tenant deletes the rows of every scope {@see TenantKeyScope} gives it, then makes the
 * store of this process forget the keys it holds. The values encrypted under them can no longer be decrypted: reading
 * one throws Symfony's `DataKeyNotFoundException`. The values of the other tenants, and those of the entities every
 * tenant shares, keep their keys.
 *
 * The rows are deleted from the live database only: a backup taken before keeps them, and with them the values of the
 * tenant, until it expires. Another process forgets the keys it holds at its next reset (`kernel.reset`), after the
 * request or the message it is handling.
 */
final readonly class TenantDataKeys
{
    /**
     * @param string $table the table of the store, as `key_management.store.table` names it
     *
     * @throws InvalidArgumentException when the table is not a plain name, optionally qualified by a schema
     */
    public function __construct(
        private Connection $connection,
        private string $table,
        private DataKeyStore $store,
    ) {
        if (1 !== preg_match('/^[A-Za-z_]\w*(?:\.[A-Za-z_]\w*)?$/D', $table)) {
            throw new InvalidArgumentException(\sprintf('The table of the data keys "%s" is not a plain name.', $table));
        }
    }

    /**
     * Destroys every data key of the tenant, and returns how many were destroyed.
     */
    public function destroy(TenantId $tenant): int
    {
        try {
            return (int) $this->connection->executeStatement(
                \sprintf('DELETE FROM %s WHERE scope LIKE ?', $this->table),
                [TenantKeyScope::prefix($tenant).'%'],
            );
        } finally {
            $this->store->forget();
        }
    }
}
