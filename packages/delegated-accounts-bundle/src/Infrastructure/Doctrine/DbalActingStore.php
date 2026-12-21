<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\DelegatedAccounts\ActingChain;
use Phil\DelegatedAccounts\Contract\ActingStore;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

/**
 * The accounts each session acts for, in one table of a Doctrine DBAL connection keyed by the SHA-256 of the session
 * id: a copy of the table does not hand over the sessions it names. Each row keeps when it was saved, so that the
 * chains of sessions long gone can be purged.
 */
final readonly class DbalActingStore implements ActingStore
{
    public const string TABLE = 'phil_delegation_session';

    /** @var non-empty-string */
    private string $table;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        string $table = self::TABLE,
    ) {
        $this->table = TableName::checked($table);
    }

    /**
     * Adds the table to a schema that lacks it: the one the ORM generates, through `DelegatedAccountsSchemaListener`,
     * or one a migration builds.
     */
    public function configureSchema(Schema $schema): Schema
    {
        if ($schema->hasTable($this->table)) {
            return $schema;
        }

        return $schema->edit()->addTable($this->tableDefinition())->create();
    }

    #[Override]
    public function load(string $sessionId): ?ActingChain
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT signed_in_account_id, accounts FROM %s WHERE session_hash = ?', $this->table),
            [$this->key($sessionId)],
        );

        if (false === $row) {
            return null;
        }

        $signedIn = $row['signed_in_account_id'] ?? null;
        $accounts = \is_string($row['accounts'] ?? null) ? Names::fromJson($row['accounts']) : null;

        if (!\is_string($signedIn) || null === $accounts) {
            throw new UnexpectedValueException('A stored acting chain must name the signed-in account and a list of accounts.');
        }

        return new ActingChain($sessionId, $signedIn, $accounts);
    }

    /**
     * One transaction: the row of the session is replaced when it is there, inserted otherwise.
     */
    #[Override]
    public function save(ActingChain $chain): void
    {
        $key = $this->key($chain->sessionId);
        $values = [
            'signed_in_account_id' => $chain->signedInAccountId,
            'accounts' => json_encode($chain->accounts, \JSON_THROW_ON_ERROR),
            'saved_at' => Microseconds::of($this->clock->now()),
        ];

        $this->connection->transactional(function (Connection $connection) use ($key, $values): void {
            if (false === $connection->fetchOne(\sprintf('SELECT 1 FROM %s WHERE session_hash = ?', $this->table), [$key])) {
                $connection->insert($this->table, ['session_hash' => $key, ...$values]);
            } else {
                $connection->update($this->table, $values, ['session_hash' => $key]);
            }
        });
    }

    #[Override]
    public function forget(string $sessionId): void
    {
        $this->connection->delete($this->table, ['session_hash' => $this->key($sessionId)]);
    }

    /**
     * Forgets the chains saved before that moment: their sessions act again for the signed-in account.
     *
     * @return int how many chains were forgotten
     */
    public function purge(DateTimeImmutable $savedBefore): int
    {
        return (int) $this->connection->executeStatement(
            \sprintf('DELETE FROM %s WHERE saved_at < ?', $this->table),
            [Microseconds::of($savedBefore)],
        );
    }

    private function key(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    private function tableDefinition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->table)
            ->setColumns(
                Column::editor()->setUnquotedName('session_hash')->setTypeName(Types::STRING)->setLength(64)->setFixed(true)->create(),
                Column::editor()->setUnquotedName('signed_in_account_id')->setTypeName(Types::STRING)->setLength(255)->create(),
                Column::editor()->setUnquotedName('accounts')->setTypeName(Types::TEXT)->create(),
                Column::editor()->setUnquotedName('saved_at')->setTypeName(Types::BIGINT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('session_hash')->create())
            ->setIndexes(Index::editor()->setUnquotedName($this->table.'_saved_at')->setUnquotedColumnNames('saved_at')->create())
            ->create();
    }
}
