<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Override;
use Phil\Listings\Contract\ResponseStore;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\ListingId;
use Phil\Listings\MemberId;
use Phil\Listings\Response;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;

/**
 * The responses phil/listings counts, in `<prefix>response` of {@see MatchmakingTables}. The role of the application
 * needs `SELECT`, `INSERT` and `UPDATE` on the table.
 */
final readonly class DbalResponses implements ResponseStore
{
    private const array OPEN = [ResponseStatus::Pending->value, ResponseStatus::Accepted->value];

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = MatchmakingTables::DEFAULT_PREFIX,
    ) {
        $this->table = MatchmakingTables::responses($prefix);
    }

    #[Override]
    public function countOpen(ListingId $listing): int
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM '.$this->table.' WHERE listing = ? AND status IN (?)',
            [$listing->value, self::OPEN],
            [1 => ArrayParameterType::STRING],
        );

        return StoredRows::integer(['count' => $count], 'count', $this->table);
    }

    #[Override]
    public function hasOpen(ListingId $listing, MemberId $respondent): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM '.$this->table.' WHERE listing = ? AND respondent = ? AND status IN (?)',
            [$listing->value, $respondent->value, self::OPEN],
            [2 => ArrayParameterType::STRING],
        );
    }

    #[Override]
    public function add(Response $response): bool
    {
        return StoredRows::insert($this->connection, $this->table, ['id' => $response->id->value] + $this->values($response));
    }

    #[Override]
    public function save(Response $response): void
    {
        StoredRows::upsert($this->connection, $this->table, ['id' => $response->id->value], $this->values($response));
    }

    public function get(ResponseId $id): ?Response
    {
        $row = $this->connection->fetchAssociative('SELECT id, listing, respondent, status, sent_at, decided_at FROM '.$this->table.' WHERE id = ?', [$id->value]);

        if (false === $row) {
            return null;
        }

        $t = $this->table;
        $status = ResponseStatus::tryFrom(StoredRows::text($row, 'status', $t)) ?? throw StoredRowUnreadable::column($t, 'status');

        try {
            return Response::restore(
                ResponseId::of(StoredRows::text($row, 'id', $t)),
                ListingId::of(StoredRows::text($row, 'listing', $t)),
                MemberId::of(StoredRows::text($row, 'respondent', $t)),
                $status,
                StoredRows::instant($row, 'sent_at', $t),
                StoredRows::instantOrNull($row, 'decided_at', $t),
            );
        } catch (InvalidListing $invalidListing) {
            throw StoredRowUnreadable::row($t, $invalidListing);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function values(Response $response): array
    {
        return [
            'listing' => $response->listing->value,
            'respondent' => $response->respondent->value,
            'status' => $response->status->value,
            'sent_at' => StoredRows::write($response->sentAt),
            'decided_at' => StoredRows::writeOrNull($response->decidedAt),
        ];
    }
}
