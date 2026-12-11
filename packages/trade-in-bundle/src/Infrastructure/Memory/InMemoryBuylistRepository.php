<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Infrastructure\Memory;

use Override;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;

final class InMemoryBuylistRepository implements BuylistRepository
{
    /** @var array<string, array<string, BuylistPrice>> by SKU, then by condition */
    private array $prices = [];

    #[Override]
    public function save(BuylistPrice $price): void
    {
        $this->prices[$price->sku][$price->condition->value] = $price;
    }

    #[Override]
    public function remove(string $sku, Condition $condition): void
    {
        unset($this->prices[$sku][$condition->value]);
    }

    #[Override]
    public function find(string $sku, Condition $condition): ?BuylistPrice
    {
        return $this->prices[$sku][$condition->value] ?? null;
    }

    #[Override]
    public function ofSku(string $sku): array
    {
        return array_values(array_filter(array_map(fn (Condition $condition): ?BuylistPrice => $this->find($sku, $condition), Condition::cases())));
    }

    public function reset(): void
    {
        $this->prices = [];
    }
}
