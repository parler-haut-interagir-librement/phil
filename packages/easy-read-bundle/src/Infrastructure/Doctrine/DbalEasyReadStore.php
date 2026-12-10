<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use JsonException;
use Override;
use Phil\EasyRead\Audience;
use Phil\EasyRead\ContentRef;
use Phil\EasyRead\Contract\EasyReadStoreInterface;
use Phil\EasyRead\Exception\EasyReadExceptionInterface;
use Phil\EasyRead\Level;
use Phil\EasyRead\Review;
use Phil\EasyRead\ReviewerRole;
use Phil\EasyRead\Status;
use Phil\EasyRead\Version;
use Phil\EasyReadBundle\Application\Exception\StoredVersionUnreadable;
use Phil\EasyReadBundle\Application\Exception\ValidationConflict;

/**
 * The versions in {@see EasyReadTables}, on any platform Doctrine DBAL supports.
 *
 * A save writes the version's row and replaces the reviews of its current round, in one transaction, a savepoint when
 * the application's is open. A validated version takes the slot of its content item, level and locale: when another
 * validated version holds it, saved by a concurrent review, the database refuses the save and {@see ValidationConflict}
 * says so. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on both tables.
 */
final readonly class DbalEasyReadStore implements EasyReadStoreInterface
{
    private const string COLUMNS = 'id, content_type, content_id, level, locale, audience, barriers, body, source_fingerprint, author, revised_by, disclosure, status, created_at, updated_at, justifications, withdrawn_by, withdrawal_reason';

    private string $versions;

    private string $reviews;

    public function __construct(
        private Connection $connection,
        string $prefix = EasyReadTables::DEFAULT_PREFIX,
    ) {
        $this->versions = EasyReadTables::versions($prefix);
        $this->reviews = EasyReadTables::reviews($prefix);
    }

    #[Override]
    public function find(string $version): ?Version
    {
        return $this->versionsWhere('id = ?', [$version])[0] ?? null;
    }

    #[Override]
    public function save(Version $version): void
    {
        $values = [
            'content_type' => $version->content->type,
            'content_id' => $version->content->id,
            'level' => $version->level->value,
            'locale' => $version->locale,
            'audience' => $version->audience->description,
            'barriers' => $this->json($version->audience->barriers),
            'body' => $version->text,
            'source_fingerprint' => $version->sourceFingerprint,
            'author' => $version->author,
            'revised_by' => $version->revisedBy,
            'disclosure' => $version->disclosure,
            'status' => $version->status->value,
            'created_at' => EasyReadTables::write($version->createdAt),
            'updated_at' => EasyReadTables::write($version->updatedAt),
            'justifications' => $this->json($version->justifications),
            'withdrawn_by' => $version->withdrawnBy,
            'withdrawal_reason' => $version->withdrawalReason,
            'validated_slot' => Status::Validated === $version->status ? EasyReadTables::slot($version->content, $version->level, $version->locale) : null,
        ];

        try {
            $this->connection->transactional(function (Connection $connection) use ($version, $values): void {
                if (false === $connection->fetchOne('SELECT 1 FROM '.$this->versions.' WHERE id = ?', [$version->id])) {
                    $connection->insert($this->versions, ['id' => $version->id] + $values);
                } else {
                    $connection->update($this->versions, $values, ['id' => $version->id]);
                }

                $connection->delete($this->reviews, ['version_id' => $version->id]);

                foreach ($version->reviews as $position => $review) {
                    $connection->insert($this->reviews, [
                        'version_id' => $version->id,
                        'position' => $position,
                        'reviewer' => $review->reviewer,
                        'role' => $review->role->value,
                        'approved' => $review->approved,
                        'comment' => $review->comment,
                        'reviewed_at' => EasyReadTables::write($review->at),
                    ], ['approved' => 'boolean']);
                }
            });
        } catch (UniqueConstraintViolationException $uniqueConstraintViolationException) {
            throw ValidationConflict::for($version->id, $uniqueConstraintViolationException);
        }
    }

    #[Override]
    public function versionsOf(ContentRef $content, int $limit, int $offset): array
    {
        return $this->versionsOfQuery(
            $this->connection->getDatabasePlatform()->modifyLimitQuery($this->select('content_type = ? AND content_id = ?'), $limit, $offset),
            [$content->type, $content->id],
        );
    }

    #[Override]
    public function findValidated(ContentRef $content, Level $level, string $locale): ?Version
    {
        return $this->versionsWhere('validated_slot = ?', [EasyReadTables::slot($content, $level, $locale)])[0] ?? null;
    }

    #[Override]
    public function versionsInvolving(string $member): array
    {
        return $this->versionsWhere(
            'author = ? OR revised_by = ? OR withdrawn_by = ? OR id IN (SELECT version_id FROM '.$this->reviews.' WHERE reviewer = ?)',
            [$member, $member, $member, $member],
        );
    }

    #[Override]
    public function forgetContent(ContentRef $content): void
    {
        $this->connection->transactional(function (Connection $connection) use ($content): void {
            $where = ' WHERE content_type = ? AND content_id = ?';
            $connection->executeStatement('DELETE FROM '.$this->reviews.' WHERE version_id IN (SELECT id FROM '.$this->versions.$where.')', [$content->type, $content->id]);
            $connection->executeStatement('DELETE FROM '.$this->versions.$where, [$content->type, $content->id]);
        });
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->connection->transactional(function (Connection $connection) use ($member): void {
            foreach (['author', 'revised_by', 'withdrawn_by'] as $column) {
                $connection->update($this->versions, [$column => null], [$column => $member]);
            }

            $connection->update($this->reviews, ['reviewer' => null], ['reviewer' => $member]);
        });
    }

    /**
     * @param list<string> $parameters
     *
     * @return list<Version>
     */
    private function versionsWhere(string $condition, array $parameters): array
    {
        return $this->versionsOfQuery($this->select($condition), $parameters);
    }

    /**
     * The query of the versions that meet a condition, oldest first.
     */
    private function select(string $condition): string
    {
        return 'SELECT '.self::COLUMNS.' FROM '.$this->versions.' WHERE '.$condition.' ORDER BY created_at, id';
    }

    /**
     * The versions a query of select() reads, each with the reviews of its current round.
     *
     * @param list<string> $parameters
     *
     * @return list<Version>
     */
    private function versionsOfQuery(string $sql, array $parameters): array
    {
        $rows = $this->connection->fetchAllAssociative($sql, $parameters);

        if ([] === $rows) {
            return [];
        }

        $reviews = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT version_id, reviewer, role, approved, comment, reviewed_at FROM '.$this->reviews.' WHERE version_id IN (?) ORDER BY version_id, position',
            [array_column($rows, 'id')],
            [ArrayParameterType::STRING],
        ) as $row) {
            $reviews[$this->text($this->reviews, $row, 'version_id')][] = $this->review($row);
        }

        return array_map(fn (array $row): Version => $this->version($row, $reviews), $rows);
    }

    /**
     * @param array<string, mixed>                  $row
     * @param array<string, non-empty-list<Review>> $reviews
     */
    private function version(array $row, array $reviews): Version
    {
        $id = $this->text($this->versions, $row, 'id');
        $level = Level::tryFrom($this->text($this->versions, $row, 'level')) ?? throw StoredVersionUnreadable::column($this->versions, 'level');
        $status = Status::tryFrom($this->text($this->versions, $row, 'status')) ?? throw StoredVersionUnreadable::column($this->versions, 'status');

        try {
            $content = new ContentRef($this->text($this->versions, $row, 'content_type'), $this->text($this->versions, $row, 'content_id'));
            $audience = new Audience($this->text($this->versions, $row, 'audience'), $this->barriers($row));
        } catch (EasyReadExceptionInterface $easyReadException) {
            throw new StoredVersionUnreadable(\sprintf('A row of the table "%s" holds a content item or an audience the library refuses.', $this->versions), previous: $easyReadException);
        }

        return new Version(
            $id,
            $content,
            $level,
            $this->text($this->versions, $row, 'locale'),
            $audience,
            $this->text($this->versions, $row, 'body'),
            $this->text($this->versions, $row, 'source_fingerprint'),
            $this->nullable($this->versions, $row, 'author'),
            $this->nullable($this->versions, $row, 'disclosure'),
            $status,
            EasyReadTables::read($row['created_at'], $this->versions, 'created_at'),
            EasyReadTables::read($row['updated_at'], $this->versions, 'updated_at'),
            $this->justifications($row),
            $reviews[$id] ?? [],
            $this->nullable($this->versions, $row, 'withdrawn_by'),
            $this->nullable($this->versions, $row, 'withdrawal_reason'),
            $this->nullable($this->versions, $row, 'revised_by'),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function review(array $row): Review
    {
        $role = ReviewerRole::tryFrom($this->text($this->reviews, $row, 'role')) ?? throw StoredVersionUnreadable::column($this->reviews, 'role');

        return new Review(
            $this->nullable($this->reviews, $row, 'reviewer'),
            $role,
            (bool) $row['approved'],
            $this->nullable($this->reviews, $row, 'comment'),
            EasyReadTables::read($row['reviewed_at'], $this->reviews, 'reviewed_at'),
        );
    }

    /**
     * The barriers of the audience, a JSON list of strings.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    private function barriers(array $row): array
    {
        $decoded = $this->decoded($row, 'barriers');

        if (!array_is_list($decoded)) {
            throw StoredVersionUnreadable::column($this->versions, 'barriers');
        }

        $barriers = [];

        foreach ($decoded as $barrier) {
            if (!\is_string($barrier)) {
                throw StoredVersionUnreadable::column($this->versions, 'barriers');
            }

            $barriers[] = $barrier;
        }

        return $barriers;
    }

    /**
     * The justifications by rule, a JSON object of strings, or an empty list when there is none.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, string>
     */
    private function justifications(array $row): array
    {
        $justifications = [];

        foreach ($this->decoded($row, 'justifications') as $rule => $reason) {
            if (!\is_string($rule) || !\is_string($reason)) {
                throw StoredVersionUnreadable::column($this->versions, 'justifications');
            }

            $justifications[$rule] = $reason;
        }

        return $justifications;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<array-key, mixed>
     */
    private function decoded(array $row, string $column): array
    {
        try {
            $values = json_decode($this->text($this->versions, $row, $column), true, 2, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw new StoredVersionUnreadable(\sprintf('The column "%s" of the table "%s" holds a value the bundle does not write.', $column, $this->versions), previous: $jsonException);
        }

        if (!\is_array($values)) {
            throw StoredVersionUnreadable::column($this->versions, $column);
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function text(string $table, array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!\is_string($value)) {
            throw StoredVersionUnreadable::column($table, $column);
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function nullable(string $table, array $row, string $column): ?string
    {
        return null === ($row[$column] ?? null) ? null : $this->text($table, $row, $column);
    }

    /**
     * @param array<array-key, string> $values
     */
    private function json(array $values): string
    {
        return json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
