<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\Listings\Exception\InvalidListing;
use Phil\Listings\MemberId;
use Phil\MatchmakingBundle\Domain\ContactExchange;
use Phil\MatchmakingBundle\Domain\Contract\ContactExchanges;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;
use Phil\MatchmakingBundle\Domain\Exception\StoredRowUnreadable;
use Phil\MatchmakingBundle\Domain\ExchangeId;

/**
 * The exchanges of contacts in `<prefix>contact_exchange` of {@see MatchmakingTables}. The pair of members is unique:
 * when two scans of the same pair race, the first one saved stays and the second is not kept. The role of the
 * application needs `SELECT`, `INSERT`, `UPDATE` and `DELETE` on the table.
 */
final readonly class DbalContactExchanges implements ContactExchanges
{
    private const string COLUMNS = 'id, offerer, scanner, exchanged_at, offerer_note, scanner_note';

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = MatchmakingTables::DEFAULT_PREFIX,
    ) {
        $this->table = MatchmakingTables::exchanges($prefix);
    }

    #[Override]
    public function add(ContactExchange $exchange): bool
    {
        return StoredRows::insert($this->connection, $this->table, ['id' => $exchange->id->value] + $this->values($exchange));
    }

    #[Override]
    public function save(ContactExchange $exchange): void
    {
        StoredRows::upsert($this->connection, $this->table, ['id' => $exchange->id->value], $this->values($exchange));
    }

    #[Override]
    public function get(ExchangeId $id): ?ContactExchange
    {
        return $this->one('id = ?', $id->value);
    }

    #[Override]
    public function between(MemberId $one, MemberId $other): ?ContactExchange
    {
        return $this->one('pair = ?', $this->pair($one, $other));
    }

    #[Override]
    public function of(MemberId $member, int $limit): iterable
    {
        $sql = $this->connection->getDatabasePlatform()->modifyLimitQuery(
            'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE offerer = ? OR scanner = ? ORDER BY exchanged_at DESC, id',
            $limit,
        );

        return array_map($this->exchange(...), $this->connection->fetchAllAssociative($sql, [$member->value, $member->value]));
    }

    #[Override]
    public function delete(ExchangeId $id): void
    {
        $this->connection->delete($this->table, ['id' => $id->value]);
    }

    /**
     * The same key whichever member offered: "~" appears in no identifier.
     */
    private function pair(MemberId $one, MemberId $other): string
    {
        $members = [$one->value, $other->value];
        sort($members, \SORT_STRING);

        return implode('~', $members);
    }

    private function one(string $where, string $value): ?ContactExchange
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE '.$where, [$value]);

        return false === $row ? null : $this->exchange($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function exchange(array $row): ContactExchange
    {
        $t = $this->table;

        try {
            return ContactExchange::restore(
                ExchangeId::of(StoredRows::text($row, 'id', $t)),
                MemberId::of(StoredRows::text($row, 'offerer', $t)),
                MemberId::of(StoredRows::text($row, 'scanner', $t)),
                StoredRows::instant($row, 'exchanged_at', $t),
                StoredRows::textOrNull($row, 'offerer_note', $t),
                StoredRows::textOrNull($row, 'scanner_note', $t),
            );
        } catch (InvalidListing|InvalidQuery $invalid) {
            throw StoredRowUnreadable::row($t, $invalid);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function values(ContactExchange $exchange): array
    {
        return [
            'offerer' => $exchange->offerer->value,
            'scanner' => $exchange->scanner->value,
            'pair' => $this->pair($exchange->offerer, $exchange->scanner),
            'exchanged_at' => StoredRows::write($exchange->at),
            'offerer_note' => $exchange->noteOf($exchange->offerer),
            'scanner_note' => $exchange->noteOf($exchange->scanner),
        ];
    }
}
