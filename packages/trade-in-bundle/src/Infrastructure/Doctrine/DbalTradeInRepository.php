<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Doctrine;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Override;
use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\TradeInStatus;
use Phil\TradeInBundle\Infrastructure\Storage\TradeInDocument;
use UnexpectedValueException;

/**
 * The trade-ins in the table of TradeInTables, through Doctrine DBAL. A save updates the row of the trade-in and
 * inserts it when there is none.
 */
final readonly class DbalTradeInRepository implements TradeInRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(TradeIn $tradeIn): void
    {
        $closedAt = $tradeIn->closedAt();
        $columns = [
            'holder' => $tradeIn->holder,
            'status' => $tradeIn->status()->value,
            'closed_at' => $closedAt instanceof DateTimeImmutable ? TradeInDocument::moment($closedAt) : null,
            'document' => TradeInDocument::encode($tradeIn),
        ];

        // SQLite, the database of the tests, counts the rows an update matches; MySQL counts those it changed, none when
        // a trade-in is saved unchanged, and the lookup then keeps it from being inserted twice.
        if (0 === $this->connection->update(TradeInTables::TRADE_INS, $columns, ['id' => $tradeIn->id]) && !$this->find($tradeIn->id) instanceof TradeIn) {
            $this->connection->insert(TradeInTables::TRADE_INS, ['id' => $tradeIn->id] + $columns);
        }
    }

    #[Override]
    public function find(string $id): ?TradeIn
    {
        return $this->tradeIns($this->connection->fetchAllAssociative('SELECT id, document FROM '.TradeInTables::TRADE_INS.' WHERE id = ?', [$id]))[0] ?? null;
    }

    #[Override]
    public function ofHolder(string $holder): array
    {
        return $this->tradeIns($this->connection->fetchAllAssociative('SELECT id, document FROM '.TradeInTables::TRADE_INS.' WHERE holder = ? ORDER BY id', [$holder]));
    }

    #[Override]
    public function paidBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        return $this->tradeIns($this->connection->createQueryBuilder()
            ->select('id', 'document')
            ->from(TradeInTables::TRADE_INS)
            ->where('status = :paid', 'closed_at >= :from', 'closed_at < :until')
            ->orderBy('closed_at')
            ->addOrderBy('id')
            ->setParameter('paid', TradeInStatus::Paid->value)
            ->setParameter('from', TradeInDocument::moment($from))
            ->setParameter('until', TradeInDocument::moment($until))
            ->fetchAllAssociative());
    }

    /**
     * @param array<array<string, mixed>> $rows
     *
     * @return list<TradeIn>
     */
    private function tradeIns(array $rows): array
    {
        $tradeIns = [];

        foreach ($rows as $row) {
            if (!\is_string($row['id'] ?? null) || !\is_string($row['document'] ?? null)) {
                throw new UnexpectedValueException('A row of the trade-ins has no identifier or no document.');
            }

            $tradeIns[] = TradeInDocument::decode($row['id'], $row['document']);
        }

        return $tradeIns;
    }
}
