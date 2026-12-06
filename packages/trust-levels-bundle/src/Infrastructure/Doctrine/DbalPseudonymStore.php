<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Override;
use Phil\TrustLevels\Contract\PseudonymStoreInterface;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevelsBundle\Application\Exception\StoredTrustUnreadable;

/**
 * Who wears each pseudonym, one row per context and handle in {@see TrustTables::pseudonyms()}. A record is never
 * replaced: the primary key refuses a second one, and the first stays, until the erasure of its member deletes it.
 */
final readonly class DbalPseudonymStore implements PseudonymStoreInterface
{
    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = TrustTables::DEFAULT_PREFIX,
    ) {
        $this->table = TrustTables::pseudonyms($prefix);
    }

    #[Override]
    public function find(string $context, string $handle): ?PseudonymRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT member, since FROM '.$this->table.' WHERE context = ? AND handle = ?',
            [$context, $handle],
        );

        if (false === $row) {
            return null;
        }

        if (!\is_string($row['member'])) {
            throw StoredTrustUnreadable::column($this->table, 'member');
        }

        return new PseudonymRecord($handle, $context, $row['member'], TrustTables::read($row['since'], $this->table, 'since'));
    }

    #[Override]
    public function add(PseudonymRecord $record): void
    {
        try {
            // In a transaction of its own, a savepoint inside the application's: PostgreSQL aborts the whole
            // transaction a refused statement runs in, and the savepoint keeps the application's alive.
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->table, [
                'context' => $record->context,
                'handle' => $record->handle,
                'member' => $record->member,
                'since' => TrustTables::write($record->since),
            ]));
        } catch (UniqueConstraintViolationException) {
            // The pseudonym is already recorded in its context: the first record stays.
        }
    }

    /**
     * The pseudonyms the member wears, by context then handle.
     *
     * @return list<PseudonymRecord>
     */
    public function of(string $member): array
    {
        $records = [];

        foreach ($this->connection->fetchAllAssociative('SELECT context, handle, since FROM '.$this->table.' WHERE member = ? ORDER BY context, handle', [$member]) as $row) {
            if (!\is_string($row['context'])) {
                throw StoredTrustUnreadable::column($this->table, 'context');
            }

            if (!\is_string($row['handle'])) {
                throw StoredTrustUnreadable::column($this->table, 'handle');
            }

            $records[] = new PseudonymRecord($row['handle'], $row['context'], $member, TrustTables::read($row['since'], $this->table, 'since'));
        }

        return $records;
    }

    /**
     * Deletes the records of the pseudonyms the member wears: no moderator can unmask them any more.
     */
    public function forget(string $member): void
    {
        $this->connection->delete($this->table, ['member' => $member]);
    }
}
