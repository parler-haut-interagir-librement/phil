<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\DelegatedAccounts\Contract\DelegationStore;
use Phil\DelegatedAccounts\Delegation;
use Phil\DelegatedAccounts\DelegationKind;
use UnexpectedValueException;

/**
 * The delegations in one table of a Doctrine DBAL connection, one row each, ended and revoked ones kept: they are the
 * history of who acted for whom. Instants are whole microseconds since the epoch, read back in UTC; the rights a JSON
 * list; an unknown end 1, a known one 0. Every value is bound as text, which each platform casts to its column. A row
 * is read back through the library's own constructors, so a row that breaks a rule of a delegation is refused rather
 * than trusted.
 *
 * Identifiers compare byte by byte: `Ab12` and `aB12` are two accounts. On MySQL and MariaDB, whose default collations
 * fold case and accents, their columns take `utf8mb4_bin`, and every answer is compared again, for a table created
 * before.
 */
final readonly class DbalDelegationStore implements DelegationStore
{
    public const string TABLE = 'phil_delegation';

    private const string COLUMNS = 'id, kind, actor_id, subject_id, rights, starts_at, ends_at, end_unknown, context, granted_by, granted_at, revoked_at, revoked_by';

    /** @var non-empty-string */
    private string $table;

    public function __construct(
        private Connection $connection,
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
    public function get(string $id): ?Delegation
    {
        $row = $this->connection->fetchAssociative(\sprintf('SELECT %s FROM %s WHERE id = ?', self::COLUMNS, $this->table), [$id]);

        return false === $row || $row['id'] !== $id ? null : $this->delegation($row);
    }

    /**
     * One transaction: the row is replaced when the id is known, inserted otherwise. An id the table takes for another
     * one is inserted, and refused by the primary key, rather than written over it.
     */
    #[Override]
    public function save(Delegation $delegation): void
    {
        $values = [
            'kind' => $delegation->kind->value,
            'actor_id' => $delegation->actorId,
            'subject_id' => $delegation->subjectId,
            'rights' => json_encode($delegation->rights, \JSON_THROW_ON_ERROR),
            'starts_at' => Microseconds::of($delegation->startsAt),
            'ends_at' => $delegation->endsAt instanceof DateTimeImmutable ? Microseconds::of($delegation->endsAt) : null,
            'end_unknown' => $delegation->endUnknown ? 1 : 0,
            'context' => $delegation->context,
            'granted_by' => $delegation->grantedBy,
            'granted_at' => Microseconds::of($delegation->grantedAt),
            'revoked_at' => $delegation->revokedAt instanceof DateTimeImmutable ? Microseconds::of($delegation->revokedAt) : null,
            'revoked_by' => $delegation->revokedBy,
        ];
        $this->connection->transactional(function (Connection $connection) use ($delegation, $values): void {
            if ($delegation->id === $connection->fetchOne(\sprintf('SELECT id FROM %s WHERE id = ?', $this->table), [$delegation->id])) {
                $connection->update($this->table, $values, ['id' => $delegation->id]);
            } else {
                $connection->insert($this->table, ['id' => $delegation->id, ...$values]);
            }
        });
    }

    #[Override]
    public function ofActor(string $actorId): array
    {
        return array_values(array_filter($this->select('actor_id = ?', [$actorId]), static fn (Delegation $delegation): bool => $delegation->actorId === $actorId));
    }

    #[Override]
    public function ofSubject(string $subjectId): array
    {
        return array_values(array_filter($this->select('subject_id = ?', [$subjectId]), static fn (Delegation $delegation): bool => $delegation->subjectId === $subjectId));
    }

    /**
     * The rows whose end or revocation falls in the window: the effective end is one of the two, so none is missed.
     */
    #[Override]
    public function endingBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $from = Microseconds::of($from);
        $until = Microseconds::of($until);

        return $this->select(
            '(ends_at >= ? AND ends_at < ?) OR (revoked_at >= ? AND revoked_at < ?)',
            [$from, $until, $from, $until],
        );
    }

    /**
     * @param list<string|int> $parameters
     *
     * @return list<Delegation> by start, then by id
     */
    private function select(string $where, array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s WHERE %s ORDER BY starts_at, id', self::COLUMNS, $this->table, $where), $parameters);

        return array_map($this->delegation(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function delegation(array $row): Delegation
    {
        $kind = DelegationKind::tryFrom($this->text($row, 'kind'));

        if (!$kind instanceof DelegationKind) {
            throw new UnexpectedValueException(\sprintf('The delegation "%s" has an unknown kind.', $this->text($row, 'id')));
        }

        $rights = Names::fromJson($this->text($row, 'rights'));

        if (null === $rights) {
            throw new UnexpectedValueException(\sprintf('The rights of the delegation "%s" are not a list of names.', $this->text($row, 'id')));
        }

        $endUnknown = match (Microseconds::integer($row['end_unknown'])) {
            1 => true,
            0 => false,
            default => throw new UnexpectedValueException(\sprintf('The delegation "%s" has an end neither known nor unknown.', self::text($row, 'id'))),
        };

        $delegation = $endUnknown
            ? Delegation::withUnknownEnd(
                $this->text($row, 'id'),
                $kind,
                $this->text($row, 'actor_id'),
                $this->text($row, 'subject_id'),
                $rights,
                Microseconds::toInstant($row['starts_at']),
                $this->text($row, 'granted_by'),
                Microseconds::toInstant($row['granted_at']),
                $this->nullableText($row, 'context'),
            )
            : Delegation::until(
                $this->text($row, 'id'),
                $kind,
                $this->text($row, 'actor_id'),
                $this->text($row, 'subject_id'),
                $rights,
                Microseconds::toInstant($row['starts_at']),
                Microseconds::toNullableInstant($row['ends_at']),
                $this->text($row, 'granted_by'),
                Microseconds::toInstant($row['granted_at']),
                $this->nullableText($row, 'context'),
            );

        $revokedAt = Microseconds::toNullableInstant($row['revoked_at']);

        return $revokedAt instanceof DateTimeImmutable ? $delegation->revoked($this->text($row, 'revoked_by'), $revokedAt) : $delegation;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw new UnexpectedValueException(\sprintf('The column "%s" of a delegation must be text, %s given.', $column, get_debug_type($value)));
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function nullableText(array $row, string $column): ?string
    {
        return null === ($row[$column] ?? null) ? null : $this->text($row, $column);
    }

    /**
     * One row per delegation, the accounts indexed for the questions of the `act` claim, the end and the revocation
     * for the shifts.
     */
    private function tableDefinition(): Table
    {
        $binary = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
        $identifier = static function (string $name, bool $nullable = false) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength(255)->setNotNull(!$nullable);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };
        $instant = static fn (string $name, bool $nullable = false): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::BIGINT)->setNotNull(!$nullable)->create();

        return Table::editor()
            ->setUnquotedName($this->table)
            ->setColumns(
                $identifier('id'),
                Column::editor()->setUnquotedName('kind')->setTypeName(Types::STRING)->setLength(16)->create(),
                $identifier('actor_id'),
                $identifier('subject_id'),
                Column::editor()->setUnquotedName('rights')->setTypeName(Types::TEXT)->create(),
                $instant('starts_at'),
                $instant('ends_at', nullable: true),
                Column::editor()->setUnquotedName('end_unknown')->setTypeName(Types::SMALLINT)->create(),
                $identifier('context', nullable: true),
                $identifier('granted_by'),
                $instant('granted_at'),
                $instant('revoked_at', nullable: true),
                $identifier('revoked_by', nullable: true),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->table.'_actor')->setUnquotedColumnNames('actor_id', 'subject_id')->create(),
                Index::editor()->setUnquotedName($this->table.'_subject')->setUnquotedColumnNames('subject_id')->create(),
                Index::editor()->setUnquotedName($this->table.'_ends_at')->setUnquotedColumnNames('ends_at')->create(),
                Index::editor()->setUnquotedName($this->table.'_revoked_at')->setUnquotedColumnNames('revoked_at')->create(),
            )
            ->create();
    }
}
