<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Exception\InvalidExpiry;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ClosureReason;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Phil\ContentExpiry\Record\ReminderStage;
use UnexpectedValueException;

/**
 * The records in one table of a Doctrine DBAL connection: the one the contents and the scheduler use, so that a date and
 * its planned transition are saved together or not at all.
 */
final readonly class DbalExpiryStore implements ExpiryStore
{
    public const string TABLE = 'phil_content_expiry';

    private const array INSTANTS = [
        'tracked_at' => Types::DATETIME_UTC_IMMUTABLE,
        'verified_at' => Types::DATETIME_UTC_IMMUTABLE,
        'remind_at' => Types::DATETIME_UTC_IMMUTABLE,
        'next_review_at' => Types::DATETIME_UTC_IMMUTABLE,
        'visible_from' => Types::DATETIME_UTC_IMMUTABLE,
        'expires_at' => Types::DATETIME_UTC_IMMUTABLE,
        'expired_at' => Types::DATETIME_UTC_IMMUTABLE,
        'closed_at' => Types::DATETIME_UTC_IMMUTABLE,
        'reminder_given_up_at' => Types::DATETIME_UTC_IMMUTABLE,
        'removed_expires_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    /** @var non-empty-string */
    private string $table;

    /**
     * @throws InvalidExpiry when the table name is not one
     */
    public function __construct(
        private Connection $connection,
        string $table = self::TABLE,
    ) {
        // 50 leaves room for the suffixes of the indexes within PostgreSQL's 63 bytes.
        $this->table = 1 === preg_match('/^[a-z_][a-z0-9_]{0,49}$/D', $table)
            ? $table
            : throw InvalidExpiry::because('A table name is up to 50 lowercase letters, digits or "_", not starting with a digit.');
    }

    /**
     * Adds the table to a schema that lacks it: one a migration builds, or the one the ORM generates.
     */
    public function configureSchema(Schema $schema): Schema
    {
        return $schema->hasTable($this->table) ? $schema : $schema->edit()->addTable($this->definition())->create();
    }

    #[Override]
    public function find(Publication $publication): ?ExpiryRecord
    {
        return $this->select('kind = ? AND content_id = ? AND locale = ?', array_values($this->key($publication)))[0] ?? null;
    }

    #[Override]
    public function findAll(ContentReference $reference): array
    {
        return $this->select('kind = ? AND content_id = ?', [$reference->resourceKey, $reference->resourceId]);
    }

    #[Override]
    public function save(ExpiryRecord $record): ExpiryRecord
    {
        $saved = $record->saved();
        $key = $this->key($record->publication);
        $values = [
            'revision' => $saved->revision,
            'tracked_at' => $saved->trackedAt,
            'reviewer' => $saved->reviewer,
            'review_every_days' => $saved->reviewEveryDays,
            'verified_at' => $saved->verifiedAt,
            'verified_by' => $saved->verifiedBy,
            'verified_version' => $saved->verifiedVersion,
            'remind_at' => $saved->remindAt,
            'next_review_at' => $saved->nextReviewAt,
            'reminded' => $saved->reminded->value,
            'visible_from' => $saved->visibleFrom,
            'expires_at' => $saved->expiresAt,
            'expiry_action' => $saved->action,
            'expiry_target' => $saved->target,
            'expired_at' => $saved->expiredAt,
            'closed_at' => $saved->closedAt,
            'closure' => $saved->closure?->value,
            'blocked_reason' => $saved->blockedReason,
            'reminder_failures' => $saved->reminderFailures,
            'reminder_given_up_at' => $saved->reminderGivenUpAt,
            'removed_expires_at' => $saved->removedExpiresAt,
        ];

        if (0 !== $record->revision) {
            // The revision always changes, so MySQL counts the row it found.
            return 1 === (int) $this->connection->update($this->table, $values, [...$key, 'revision' => $record->revision], self::INSTANTS)
                ? $saved
                : throw ContentChanged::record(Text::name($record->publication));
        }

        try {
            // In a transaction of its own, a savepoint inside the caller's: PostgreSQL refuses every statement of a
            // transaction after one that failed.
            $this->connection->transactional(fn (Connection $connection): int|string => $connection->insert($this->table, [...$key, ...$values], self::INSTANTS));
        } catch (UniqueConstraintViolationException) {
            throw ContentChanged::record(Text::name($record->publication));
        }

        return $saved;
    }

    #[Override]
    public function dueForReminder(DateTimeImmutable $now, int $limit): array
    {
        return $this->select(
            'closed_at IS NULL AND ((reminded = 0 AND remind_at <= ?) OR (reminded = 1 AND next_review_at <= ?))',
            [$now, $now],
            [Types::DATETIME_UTC_IMMUTABLE, Types::DATETIME_UTC_IMMUTABLE],
            'next_review_at, kind, content_id, locale',
            $limit,
        );
    }

    #[Override]
    public function openAfter(?Publication $after, int $limit): array
    {
        if (!$after instanceof Publication) {
            return $this->select('closed_at IS NULL', limit: $limit);
        }

        [$kind, $id, $locale] = array_values($this->key($after));

        return $this->select(
            'closed_at IS NULL AND (kind > ? OR (kind = ? AND (content_id > ? OR (content_id = ? AND locale > ?))))',
            [$kind, $kind, $id, $id, $locale],
            limit: $limit,
        );
    }

    #[Override]
    public function ofPerson(string $actor): array
    {
        // MySQL pads `utf8mb4_bin` with spaces, and PostgreSQL refuses a null byte: only what may be kept is looked up.
        return Text::isActor($actor) ? $this->select('reviewer = ? OR verified_by = ?', [$actor, $actor]) : [];
    }

    #[Override]
    public function forget(string $actor): void
    {
        if (!Text::isActor($actor)) {
            return;
        }

        $this->connection->transactional(function (Connection $connection) use ($actor): void {
            foreach (['reviewer', 'verified_by'] as $column) {
                // The revision moves too: a request that read the name before must not write it back.
                $connection->executeStatement(\sprintf('UPDATE %1$s SET %2$s = NULL, revision = revision + 1 WHERE %2$s = ?', $this->table, $column), [$actor]);
            }
        });
    }

    #[Override]
    public function atomically(callable $work): mixed
    {
        return $this->connection->transactional(static fn (): mixed => $work());
    }

    /**
     * @param list<DateTimeImmutable|string> $parameters
     * @param list<string>                   $types
     *
     * @return list<ExpiryRecord>
     */
    private function select(string $condition, array $parameters = [], array $types = [], string $order = 'kind, content_id, locale', ?int $limit = null): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from($this->table)
            ->where($condition)
            ->setParameters($parameters, $types)
            ->setMaxResults($limit)
            ->orderBy($order);

        return array_map($this->record(...), $query->executeQuery()->fetchAllAssociative());
    }

    /**
     * @param array<string, mixed> $row
     */
    private function record(array $row): ExpiryRecord
    {
        $closure = $this->text($row['closure']);

        return new ExpiryRecord(
            Publication::of(ContentReference::of($this->text($row['kind']) ?? '', $this->text($row['content_id']) ?? ''), $this->text($row['locale']) ?? ''),
            $this->instant($row['tracked_at']),
            $this->integer($row['revision']),
            $this->text($row['reviewer']),
            $this->number($row['review_every_days']),
            $this->instant($row['verified_at']),
            $this->text($row['verified_by']),
            $this->number($row['verified_version']),
            $this->instant($row['remind_at']),
            $this->instant($row['next_review_at']),
            ReminderStage::from($this->integer($row['reminded'])),
            $this->instant($row['visible_from']),
            $this->instant($row['expires_at']),
            $this->text($row['expiry_action']),
            $this->text($row['expiry_target']),
            $this->instant($row['expired_at']),
            $this->instant($row['closed_at']),
            null === $closure ? null : ClosureReason::from($closure),
            $this->text($row['blocked_reason']),
            $this->integer($row['reminder_failures']),
            $this->instant($row['reminder_given_up_at']),
            $this->instant($row['removed_expires_at']),
        );
    }

    private function instant(mixed $value): ?DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return null === $instant || $instant instanceof DateTimeImmutable ? $instant : throw new UnexpectedValueException('An instant of a stored expiry record is not one.');
    }

    private function text(mixed $value): ?string
    {
        return null === $value || \is_string($value) ? $value : throw new UnexpectedValueException('A text column of a stored expiry record is not text.');
    }

    private function number(mixed $value): ?int
    {
        return null === $value ? null : $this->integer($value);
    }

    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new UnexpectedValueException('A number of a stored expiry record is not one.');
    }

    /**
     * @return array{kind: string, content_id: string, locale: string}
     */
    private function key(Publication $publication): array
    {
        return [
            'kind' => $publication->reference->resourceKey,
            'content_id' => $publication->reference->resourceId,
            'locale' => $publication->locale->value,
        ];
    }

    private function definition(): Table
    {
        return Table::editor()
            ->setUnquotedName($this->table)
            ->setColumns(
                $this->textColumn('kind', 64),
                $this->textColumn('content_id', 64),
                $this->textColumn('locale', 6),
                $this->column('revision', Types::INTEGER),
                $this->column('tracked_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->textColumn('reviewer', 128, true),
                $this->column('review_every_days', Types::INTEGER, true),
                $this->column('verified_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->textColumn('verified_by', 128, true),
                $this->column('verified_version', Types::INTEGER, true),
                $this->column('remind_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->column('next_review_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->column('reminded', Types::SMALLINT),
                $this->column('visible_from', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->column('expires_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->textColumn('expiry_action', 64, true),
                $this->textColumn('expiry_target', 191, true),
                $this->column('expired_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->column('closed_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->textColumn('closure', 32, true),
                $this->textColumn('blocked_reason', 500, true),
                $this->column('reminder_failures', Types::INTEGER),
                $this->column('reminder_given_up_at', Types::DATETIME_UTC_IMMUTABLE, true),
                $this->column('removed_expires_at', Types::DATETIME_UTC_IMMUTABLE, true),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('kind', 'content_id', 'locale')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName($this->table.'_to_remind')->setUnquotedColumnNames('reminded', 'remind_at')->create(),
                Index::editor()->setUnquotedName($this->table.'_to_review')->setUnquotedColumnNames('reminded', 'next_review_at')->create(),
                Index::editor()->setUnquotedName($this->table.'_reviewer')->setUnquotedColumnNames('reviewer')->create(),
                Index::editor()->setUnquotedName($this->table.'_verifier')->setUnquotedColumnNames('verified_by')->create(),
            )
            ->create();
    }

    /**
     * Compared byte for byte, and wide enough for any UTF-8: MySQL and MariaDB fold case and accents by default, and an old
     * database refuses an emoji.
     *
     * @param non-empty-string $name
     */
    private function textColumn(string $name, int $length, bool $nullable = false): Column
    {
        $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable);

        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
        }

        return $column->create();
    }

    /**
     * @param non-empty-string $name
     */
    private function column(string $name, string $type, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName($type)->setNotNull(!$nullable)->create();
    }
}
