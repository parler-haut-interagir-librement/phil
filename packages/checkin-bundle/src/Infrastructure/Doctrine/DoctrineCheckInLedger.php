<?php

declare(strict_types=1);

namespace Phil\CheckinBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\Checkin\Attendance;
use Phil\Checkin\CheckIn;
use Phil\Checkin\CheckpointId;
use Phil\Checkin\Contract\AdmissionHistory;
use Phil\Checkin\Contract\CheckInLedger;
use Phil\Checkin\DeviceId;
use Phil\Checkin\Direction;
use Phil\Checkin\ScanId;
use Phil\Checkin\ScanOutcome;

/**
 * The check-ins in one table, by plain queries on a Doctrine connection. The scan identifier is the primary key and
 * the credential with the sequence a unique key, so that a scan sent twice, or two admissions decided on the same
 * attendance, are refused by the database itself. Instants are Unix timestamps; the scanned code is never stored.
 *
 * The attendance of a credential is folded from its admissions and check-outs: the highest sequence is the version,
 * the admissions are the entries, the direction of the last one says whether the holder is inside. The instants of the
 * scans are read beside it, for an exit synchronised after the return of its holder, or refused: see `Attendance::$toVerify`.
 *
 * **Identifiers compare byte by byte.** On MySQL and MariaDB, whose default collations fold case and accents, the scan,
 * the credential, the checkpoint and the device take `utf8mb4` and `utf8mb4_bin`, so that the attendance of the
 * credential `Badge-7` is never folded with that of `badge-7`; PostgreSQL's default collations are deterministic and
 * SQLite compares bytes, so their columns keep the default.
 *
 * @phpstan-type Row array{id: string, credential_id: string, checkpoint: string, direction: string, outcome: string, device: string, scanned_at: int|string, recorded_at: int|string, sequence: int|string|null, offline: bool|int|string, conflict: ?string}
 */
final readonly class DoctrineCheckInLedger implements CheckInLedger, AdmissionHistory
{
    public const string TABLE = 'phil_checkin_scan';

    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function attendance(string $credentialId): Attendance
    {
        return $this->attendances([$credentialId])[$credentialId];
    }

    #[Override]
    public function attendances(array $credentialIds): array
    {
        $attendances = array_fill_keys($credentialIds, Attendance::none());
        /** @var list<array{credential_id: string, version: int|string, entries: int|string, last_entry_at: int|string|null, last_exit_at: int|string|null, turned_away_at: int|string|null, exit_refused_at: int|string|null, direction: string, offline: bool|int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(\sprintf(
            <<<'SQL'
                SELECT s.credential_id, s.direction, s.offline, l.version, l.entries, l.last_entry_at, l.last_exit_at,
                    (SELECT MAX(r.scanned_at) FROM %1$s r WHERE r.credential_id = s.credential_id AND r.outcome = 'already_admitted' AND (r.recorded_at <= s.recorded_at OR r.conflict = 'admitted')) AS turned_away_at,
                    (SELECT MAX(x.scanned_at) FROM %1$s x WHERE x.credential_id = s.credential_id AND x.direction = 'out' AND x.outcome IN ('revoked', 'wrong_checkpoint')) AS exit_refused_at
                FROM %1$s s
                INNER JOIN (
                    SELECT credential_id, MAX(sequence) AS version, SUM(CASE WHEN direction = 'in' THEN 1 ELSE 0 END) AS entries,
                        MAX(CASE WHEN direction = 'in' THEN scanned_at END) AS last_entry_at, MAX(CASE WHEN direction = 'out' THEN scanned_at END) AS last_exit_at
                    FROM %1$s WHERE credential_id IN (?) AND sequence IS NOT NULL GROUP BY credential_id
                ) l ON l.credential_id = s.credential_id AND l.version = s.sequence
                SQL,
            self::TABLE,
        ), [$credentialIds], [ArrayParameterType::STRING]);

        foreach ($rows as $row) {
            $attendances[$row['credential_id']] = Attendance::restore(
                (int) $row['version'],
                (int) $row['entries'],
                Direction::In->value === $row['direction'],
                $this->instant($row['last_entry_at']),
                $this->instant($row['last_exit_at']),
                $this->instant($row['turned_away_at']),
                (bool) $row['offline'],
                $this->instant($row['exit_refused_at']),
            );
        }

        return $attendances;
    }

    private function instant(int|string|null $timestamp): ?DateTimeImmutable
    {
        return null === $timestamp ? null : new DateTimeImmutable('@'.$timestamp);
    }

    #[Override]
    public function find(ScanId $id): ?CheckIn
    {
        /** @var Row|false $row */
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE id = ?', [$id->value]);

        return false === $row ? null : $this->restore($row);
    }

    #[Override]
    public function admissionsOf(array $credentialIds): array
    {
        /** @var list<Row> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE credential_id IN (?) AND outcome = ? ORDER BY scanned_at, id',
            [$credentialIds, ScanOutcome::Admitted->value],
            [ArrayParameterType::STRING, ParameterType::STRING],
        );

        return array_map($this->restore(...), $rows);
    }

    /**
     * @param Row $row
     */
    private function restore(array $row): CheckIn
    {
        return CheckIn::restore(
            ScanId::of($row['id']),
            $row['credential_id'],
            CheckpointId::of($row['checkpoint']),
            Direction::from($row['direction']),
            ScanOutcome::from($row['outcome']),
            DeviceId::of($row['device']),
            new DateTimeImmutable('@'.$row['scanned_at']),
            new DateTimeImmutable('@'.$row['recorded_at']),
            null === $row['sequence'] ? null : (int) $row['sequence'],
            (bool) $row['offline'],
            null === $row['conflict'] ? null : ScanOutcome::from($row['conflict']),
        );
    }

    #[Override]
    public function append(CheckIn $checkIn): bool
    {
        try {
            $this->connection->insert(self::TABLE, [
                'id' => $checkIn->id->value,
                'credential_id' => $checkIn->credentialId,
                'sequence' => $checkIn->sequence,
                'checkpoint' => $checkIn->checkpoint->value,
                'direction' => $checkIn->direction->value,
                'outcome' => $checkIn->outcome->value,
                'conflict' => $checkIn->conflict?->value,
                'device' => $checkIn->device->value,
                'offline' => $checkIn->offline,
                'scanned_at' => $checkIn->scannedAt->getTimestamp(),
                'recorded_at' => $checkIn->recordedAt->getTimestamp(),
            ], [
                'offline' => ParameterType::BOOLEAN,
                'scanned_at' => ParameterType::INTEGER,
                'recorded_at' => ParameterType::INTEGER,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    /**
     * The schema with the check-in table added, unless it is already there: for the schema the ORM generates, and for
     * an application that creates the table itself.
     */
    public function configureSchema(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        return $schema->edit()->addTable($this->tableDefinition())->create();
    }

    private function tableDefinition(): Table
    {
        $binary = $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
        $string = static fn (string $name, int $length, bool $notNull = true): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull($notNull)->create();
        $key = static function (string $name, int $length) use ($binary): Column {
            $column = Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length);

            if ($binary) {
                $column->setCharset('utf8mb4')->setCollation('utf8mb4_bin');
            }

            return $column->create();
        };

        return Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                $key('id', 64),
                $key('credential_id', 128),
                Column::editor()->setUnquotedName('sequence')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                $key('checkpoint', 64),
                $string('direction', 3),
                $string('outcome', 32),
                $string('conflict', 32, false),
                $key('device', 64),
                Column::editor()->setUnquotedName('offline')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('scanned_at')->setTypeName(Types::BIGINT)->create(),
                Column::editor()->setUnquotedName('recorded_at')->setTypeName(Types::BIGINT)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName(self::TABLE.'_sequence')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('credential_id', 'sequence')->create(),
                Index::editor()->setUnquotedName(self::TABLE.'_checkpoint')->setUnquotedColumnNames('checkpoint', 'scanned_at')->create(),
            )
            ->create();
    }
}
