<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\VerificationMarks\Contract\VerificationMarksStoreInterface;
use Phil\VerificationMarks\DomainChallenge;
use Phil\VerificationMarks\DomainProof;
use Phil\VerificationMarks\Exception\MarkLimitReached;
use Phil\VerificationMarks\Exception\VerificationMarksExceptionInterface;
use Phil\VerificationMarks\Kind;
use Phil\VerificationMarks\Mark;
use Phil\VerificationMarks\SubjectRef;
use Phil\VerificationMarksBundle\Application\Contract\ExpiredChallengesInterface;
use Phil\VerificationMarksBundle\Application\Exception\StandingMarkExists;
use Phil\VerificationMarksBundle\Application\Exception\StoredMarkUnreadable;
use ValueError;

/**
 * The marks and the domain challenges in the tables of {@see VerificationMarksTables}, on any platform Doctrine DBAL
 * supports.
 *
 * A standing mark fills `standing_key`, whose unique index refuses a second standing mark of the same subject, kind and
 * claim: of two requests that give it at once, the second gets `StandingMarkExists`. It also takes the lowest free place
 * of its subject, `standing_slot`, whose unique index refuses the fifty-first standing mark the library's count lets in
 * during a race: the store then tries the next free place, or refuses with `MarkLimitReached` when none is left. The
 * `INSERT` runs in a transaction of its own, a savepoint when the application's is open, so that a refusal does not
 * abort the application's transaction on PostgreSQL. Marks are read in the order they were issued: by instant, then by
 * identifier, a ULID that grows with time. The role of the application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on both tables.
 */
final readonly class DbalVerificationMarksStore implements VerificationMarksStoreInterface, ExpiredChallengesInterface
{
    private const string COLUMNS = 'id, subject_type, subject_id, kind, claim, issuer, issued_at, checked_at, proof, revoked_at, revoked_by, revocation_reason';

    private const string MARKS = VerificationMarksTables::MARKS;

    private const string CHALLENGES = VerificationMarksTables::CHALLENGES;

    private const string ORDER = ' ORDER BY issued_at, id';

    private const array TYPES = [
        'issued_at' => Types::DATETIME_UTC_IMMUTABLE,
        'checked_at' => Types::DATETIME_UTC_IMMUTABLE,
        'revoked_at' => Types::DATETIME_UTC_IMMUTABLE,
    ];

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function find(string $mark): ?Mark
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::MARKS.' WHERE id = ?', [$mark]);

        return false === $row ? null : $this->mark($row);
    }

    /**
     * @throws StandingMarkExists when another request saved the same standing mark first
     * @throws MarkLimitReached   when other requests took the last places of the subject first
     */
    #[Override]
    public function save(Mark $mark): void
    {
        $standing = $mark->isStanding();
        $values = [
            'subject_type' => $mark->subject->type,
            'subject_id' => $mark->subject->id,
            'kind' => $mark->kind->value,
            'claim' => $mark->claim,
            'standing_key' => $standing ? $this->standingKey($mark->subject, $mark->kind, $mark->claim) : null,
            'issuer' => $mark->issuer,
            'issued_at' => $mark->issuedAt,
            'checked_at' => $mark->checkedAt,
            'proof' => $mark->proof,
            'revoked_at' => $mark->revokedAt,
            'revoked_by' => $mark->revokedBy,
            'revocation_reason' => $mark->revocationReason,
        ];

        // MySQL counts the rows an UPDATE changes, not those it matches: whether the row exists is read apart.
        if (false !== $this->connection->fetchOne('SELECT 1 FROM '.self::MARKS.' WHERE id = ?', [$mark->id])) {
            // A standing mark keeps its place; a revoked one gives it back.
            $this->connection->update(self::MARKS, $standing ? $values : [...$values, 'standing_slot' => null], ['id' => $mark->id], self::TYPES);

            return;
        }

        if (!$standing) {
            $this->connection->insert(self::MARKS, ['id' => $mark->id, ...$values], self::TYPES);

            return;
        }

        // A place refused was taken by another request meanwhile: the next free one is tried, never one tried before.
        $slot = $this->freeSlot($mark->subject, 0);

        while (null !== $slot) {
            if ($this->insert(['id' => $mark->id, ...$values, 'standing_slot' => $slot])) {
                return;
            }

            if ($this->findStanding($mark->subject, $mark->kind, $mark->claim) instanceof Mark) {
                throw StandingMarkExists::for($mark->subject->key(), $mark->kind->value);
            }

            $slot = $this->freeSlot($mark->subject, $slot + 1);
        }

        throw MarkLimitReached::for($mark->subject->key(), VerificationMarksTables::SLOTS);
    }

    #[Override]
    public function marksOf(SubjectRef $subject): array
    {
        return $this->marks('SELECT '.self::COLUMNS.' FROM '.self::MARKS.' WHERE subject_type = ? AND subject_id = ?'.self::ORDER, [$subject->type, $subject->id]);
    }

    #[Override]
    public function findStanding(SubjectRef $subject, Kind $kind, string $claim): ?Mark
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::MARKS.' WHERE standing_key = ?', [$this->standingKey($subject, $kind, $claim)]);

        return false === $row ? null : $this->mark($row);
    }

    #[Override]
    public function countStanding(SubjectRef $subject): int
    {
        // The identifiers rather than COUNT(*), whose type each driver gives its own way: the library keeps a subject to
        // fifty standing marks.
        return \count($this->connection->fetchFirstColumn('SELECT id FROM '.self::MARKS.' WHERE subject_type = ? AND subject_id = ? AND revoked_at IS NULL', [$subject->type, $subject->id]));
    }

    #[Override]
    public function subjectsWith(Kind $kind, int $limit, int $offset): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery(
            'SELECT subject_type, subject_id FROM '.self::MARKS.' WHERE kind = ? AND revoked_at IS NULL GROUP BY subject_type, subject_id ORDER BY MIN(issued_at), MIN(id)',
            $limit,
            $offset,
        );

        return array_map(
            fn (array $row): SubjectRef => $this->read(self::MARKS, 'subject', fn (): SubjectRef => new SubjectRef($this->text($row['subject_type']), $this->text($row['subject_id']))),
            $this->connection->fetchAllAssociative($sql, [$kind->value]),
        );
    }

    #[Override]
    public function provenCheckedBefore(DateTimeImmutable $before, int $limit): array
    {
        return $this->marks(
            'SELECT '.self::COLUMNS.' FROM '.self::MARKS.' WHERE kind IN (?) AND revoked_at IS NULL AND checked_at < ? ORDER BY checked_at, id',
            [[Kind::Link->value, Kind::Domain->value], $before],
            $limit,
            [ArrayParameterType::STRING, Types::DATETIME_UTC_IMMUTABLE],
        );
    }

    #[Override]
    public function saveChallenge(DomainChallenge $challenge): void
    {
        $this->connection->transactional(function () use ($challenge): void {
            $this->deleteChallenge($challenge->subject, $challenge->proof->domain);
            $this->connection->insert(self::CHALLENGES, [
                'subject_type' => $challenge->subject->type,
                'subject_id' => $challenge->subject->id,
                'domain' => $challenge->proof->domain,
                'name' => $challenge->proof->name,
                'token' => $challenge->proof->token,
                'started_at' => $challenge->startedAt,
                'expires_at' => $challenge->expiresAt,
            ], ['started_at' => Types::DATETIME_UTC_IMMUTABLE, 'expires_at' => Types::DATETIME_UTC_IMMUTABLE]);
        });
    }

    #[Override]
    public function findChallenge(SubjectRef $subject, string $domain): ?DomainChallenge
    {
        $row = $this->connection->fetchAssociative(
            'SELECT name, token, started_at, expires_at FROM '.self::CHALLENGES.' WHERE subject_type = ? AND subject_id = ? AND domain = ?',
            [$subject->type, $subject->id, $domain],
        );

        if (false === $row) {
            return null;
        }

        return $this->read(self::CHALLENGES, $subject->key().' '.$domain, fn (): DomainChallenge => new DomainChallenge(
            $subject,
            new DomainProof($this->text($row['name']), $domain, $this->text($row['token'])),
            $this->instant($row['started_at']) ?? throw new ValueError('A challenge has a start.'),
            $this->instant($row['expires_at']) ?? throw new ValueError('A challenge has an end.'),
        ));
    }

    #[Override]
    public function deleteChallenge(SubjectRef $subject, string $domain): void
    {
        $this->connection->delete(self::CHALLENGES, ['subject_type' => $subject->type, 'subject_id' => $subject->id, 'domain' => $domain]);
    }

    #[Override]
    public function purgeExpiredChallenges(DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.self::CHALLENGES.' WHERE expires_at <= ?', [$now], [Types::DATETIME_UTC_IMMUTABLE]);
    }

    #[Override]
    public function marksInvolving(string $member): array
    {
        return $this->marks('SELECT '.self::COLUMNS.' FROM '.self::MARKS.' WHERE issuer = ? OR revoked_by = ?'.self::ORDER, [$member, $member]);
    }

    #[Override]
    public function forgetSubject(SubjectRef $subject): void
    {
        $this->connection->transactional(function () use ($subject): void {
            $this->connection->delete(self::MARKS, ['subject_type' => $subject->type, 'subject_id' => $subject->id]);
            $this->connection->delete(self::CHALLENGES, ['subject_type' => $subject->type, 'subject_id' => $subject->id]);
        });
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->connection->transactional(function () use ($member): void {
            foreach (['issuer', 'revoked_by'] as $column) {
                $this->connection->update(self::MARKS, [$column => null], [$column => $member]);
            }
        });
    }

    /**
     * Inserts the standing mark in a transaction of its own.
     *
     * @param array<string, mixed> $row
     *
     * @return bool false when a unique index refused it
     */
    private function insert(array $row): bool
    {
        try {
            $this->connection->transactional(fn (): int|string => $this->connection->insert(self::MARKS, $row, self::TYPES));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * The lowest place of the subject from that one on that no standing mark holds, or null when none is left.
     */
    private function freeSlot(SubjectRef $subject, int $from): ?int
    {
        $taken = array_map(
            fn (mixed $slot): mixed => $this->connection->convertToPHPValue($slot, Types::SMALLINT),
            $this->connection->fetchFirstColumn('SELECT standing_slot FROM '.self::MARKS.' WHERE subject_type = ? AND subject_id = ? AND standing_slot IS NOT NULL', [$subject->type, $subject->id]),
        );

        for ($slot = $from; $slot < VerificationMarksTables::SLOTS; ++$slot) {
            if (!\in_array($slot, $taken, true)) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * What the unique index compares: the subject, the kind and the claim, each apart, as a SHA-256 digest in hexadecimal.
     */
    private function standingKey(SubjectRef $subject, Kind $kind, string $claim): string
    {
        return hash('sha256', $subject->key()."\0".$kind->value."\0".$claim);
    }

    /**
     * @param list<mixed>               $parameters
     * @param array<int<0, max>, mixed> $types
     *
     * @return list<Mark>
     */
    private function marks(string $sql, array $parameters, ?int $limit = null, array $types = []): array
    {
        if (null !== $limit) {
            $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit);
        }

        /** @var array<int<0, max>, ArrayParameterType|string> $types */
        return array_map($this->mark(...), $this->connection->fetchAllAssociative($sql, $parameters, $types));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws StoredMarkUnreadable when the row holds what the bundle never writes
     */
    private function mark(array $row): Mark
    {
        return $this->read(self::MARKS, \is_string($row['id']) ? $row['id'] : '', fn (): Mark => new Mark(
            $this->text($row['id']),
            new SubjectRef($this->text($row['subject_type']), $this->text($row['subject_id'])),
            Kind::from($this->text($row['kind'])),
            $this->text($row['claim']),
            $this->nullable($row['issuer']),
            $this->instant($row['issued_at']) ?? throw new ValueError('A mark has an issue.'),
            $this->instant($row['checked_at']) ?? throw new ValueError('A mark has a check.'),
            $this->nullable($row['proof']),
            $this->instant($row['revoked_at']),
            $this->nullable($row['revoked_by']),
            $this->nullable($row['revocation_reason']),
        ));
    }

    /**
     * @template T
     *
     * @param callable(): T $read
     *
     * @return T
     *
     * @throws StoredMarkUnreadable when the read meets a value the library or DBAL refuses
     */
    private function read(string $table, string $id, callable $read): mixed
    {
        try {
            return $read();
        } catch (VerificationMarksExceptionInterface|ConversionException|ValueError $exception) {
            throw StoredMarkUnreadable::row($table, $id, $exception);
        }
    }

    private function instant(mixed $value): ?DateTimeImmutable
    {
        $instant = $this->connection->convertToPHPValue($value, Types::DATETIME_UTC_IMMUTABLE);

        return $instant instanceof DateTimeImmutable ? $instant : null;
    }

    private function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw new ValueError('A column holds text.');
    }

    private function nullable(mixed $value): ?string
    {
        return null === $value ? null : $this->text($value);
    }
}
