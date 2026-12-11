<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Override;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\MatchmakingBundle\Domain\Attendance;
use Phil\MatchmakingBundle\Domain\Contract\ResponseRecords;
use Phil\MatchmakingBundle\Domain\DeclineReason;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\ResponseRecord;

/**
 * What matchmaking keeps of each response, in `<prefix>response_record` of {@see MatchmakingTables}. The sweep reads
 * it by status and deadline, the response time by author and decision. The role of the application needs `SELECT`,
 * `INSERT` and `UPDATE` on the table.
 */
final readonly class DbalResponseRecords implements ResponseRecords
{
    private const string COLUMNS = 'id, listing, author, respondent, status, sent_at, answer_by, decided_at, decline_reason, attendance';

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = MatchmakingTables::DEFAULT_PREFIX,
    ) {
        $this->table = MatchmakingTables::records($prefix);
    }

    #[Override]
    public function saveRecord(ResponseRecord $record): void
    {
        StoredRows::upsert($this->connection, $this->table, ['id' => $record->response->value], [
            'listing' => $record->listing->value,
            'author' => $record->author->value,
            'respondent' => $record->respondent->value,
            'status' => $record->status->value,
            'sent_at' => StoredRows::write($record->sentAt),
            'answer_by' => StoredRows::writeOrNull($record->answerBy),
            'decided_at' => StoredRows::writeOrNull($record->decidedAt),
            'decline_reason' => $record->declineReason?->value,
            'attendance' => $record->attendance?->value,
        ]);
    }

    #[Override]
    public function record(ResponseId $response): ?ResponseRecord
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE id = ?', [$response->value]);

        return false === $row ? null : $this->recordOf($row);
    }

    #[Override]
    public function overdue(DateTimeImmutable $at, int $limit): iterable
    {
        return $this->records(
            'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE status = ? AND answer_by <= ? ORDER BY answer_by, id',
            [ResponseStatus::Pending->value, StoredRows::write($at)],
            $limit,
        );
    }

    #[Override]
    public function decisionsFor(MemberId $author, int $limit): iterable
    {
        return $this->records(
            'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE author = ? AND answer_by IS NOT NULL AND status IN (?) ORDER BY decided_at DESC, id',
            [$author->value, [ResponseStatus::Accepted->value, ResponseStatus::Declined->value]],
            $limit,
            [1 => ArrayParameterType::STRING],
        );
    }

    /**
     * @param list<string|list<string>>              $params
     * @param array<int<0, max>, ArrayParameterType> $types
     *
     * @return list<ResponseRecord>
     */
    private function records(string $sql, array $params, int $limit, array $types = []): array
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery($sql, $limit);

        return array_map($this->recordOf(...), $this->connection->fetchAllAssociative($sql, $params, $types));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function recordOf(array $row): ResponseRecord
    {
        $t = $this->table;
        $status = ResponseStatus::tryFrom(StoredRows::text($row, 'status', $t)) ?? throw StoredRowUnreadable::column($t, 'status');
        $reason = StoredRows::textOrNull($row, 'decline_reason', $t);
        $attendance = StoredRows::textOrNull($row, 'attendance', $t);

        try {
            return ResponseRecord::restore(
                ResponseId::of(StoredRows::text($row, 'id', $t)),
                ListingId::of(StoredRows::text($row, 'listing', $t)),
                MemberId::of(StoredRows::text($row, 'author', $t)),
                MemberId::of(StoredRows::text($row, 'respondent', $t)),
                $status,
                StoredRows::instant($row, 'sent_at', $t),
                StoredRows::instantOrNull($row, 'answer_by', $t),
                StoredRows::instantOrNull($row, 'decided_at', $t),
                null === $reason ? null : DeclineReason::tryFrom($reason) ?? throw StoredRowUnreadable::column($t, 'decline_reason'),
                null === $attendance ? null : Attendance::tryFrom($attendance) ?? throw StoredRowUnreadable::column($t, 'attendance'),
            );
        } catch (InvalidListing $invalidListing) {
            throw StoredRowUnreadable::row($t, $invalidListing);
        }
    }
}
