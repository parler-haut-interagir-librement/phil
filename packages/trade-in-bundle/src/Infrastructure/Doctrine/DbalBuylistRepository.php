<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Connection;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use UnexpectedValueException;

/**
 * The buylist in the table of TradeInTables, through Doctrine DBAL.
 */
final readonly class DbalBuylistRepository implements BuylistRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    #[Override]
    public function save(BuylistPrice $price): void
    {
        $this->connection->transactional(function () use ($price): void {
            $this->remove($price->sku, $price->condition);
            $this->connection->insert(TradeInTables::BUYLIST, [
                'sku' => $price->sku,
                'item_condition' => $price->condition->value,
                'currency' => $price->cash->currency->code,
                'cash' => $price->cash->minorUnits,
                'unit_limit' => $price->limit,
            ]);
        });
    }

    #[Override]
    public function remove(string $sku, Condition $condition): void
    {
        $this->connection->delete(TradeInTables::BUYLIST, ['sku' => $sku, 'item_condition' => $condition->value]);
    }

    #[Override]
    public function find(string $sku, Condition $condition): ?BuylistPrice
    {
        $row = $this->connection->fetchAssociative('SELECT sku, item_condition, currency, cash, unit_limit FROM '.TradeInTables::BUYLIST.' WHERE sku = ? AND item_condition = ?', [$sku, $condition->value]);

        return false === $row ? null : $this->price($row);
    }

    #[Override]
    public function ofSku(string $sku): array
    {
        $prices = array_map($this->price(...), $this->connection->fetchAllAssociative('SELECT sku, item_condition, currency, cash, unit_limit FROM '.TradeInTables::BUYLIST.' WHERE sku = ?', [$sku]));
        $order = array_flip(array_map(static fn (Condition $condition): string => $condition->value, Condition::cases()));
        usort($prices, static fn (BuylistPrice $one, BuylistPrice $other): int => $order[$one->condition->value] <=> $order[$other->condition->value]);

        return $prices;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function price(array $row): BuylistPrice
    {
        $condition = Condition::tryFrom(\is_string($row['item_condition']) ? $row['item_condition'] : '');
        $limit = $row['unit_limit'];

        if (!\is_string($row['sku']) || !$condition instanceof Condition || !\is_string($row['currency']) || !is_numeric($row['cash']) || (null !== $limit && !is_numeric($limit))) {
            throw new UnexpectedValueException('A row of the buylist is not one the bundle wrote.');
        }

        return BuylistPrice::of($row['sku'], $condition, Money::of((int) $row['cash'], Currency::of($row['currency'])), null === $limit ? null : (int) $limit);
    }
}
