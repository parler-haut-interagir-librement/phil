<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\TradeInBundle\Domain\Condition;

/**
 * What a seller declares they bring: an item of the buylist, the condition they see it in, and how many units.
 */
final readonly class Item
{
    public const int MAX_QUANTITY = 10_000;

    private function __construct(
        public string $sku,
        public string $description,
        public Condition $condition,
        public int $quantity,
    ) {
    }

    public static function of(string $sku, string $description, Condition $condition, int $quantity = 1): self
    {
        return new self(Text::reference($sku, 'A SKU'), Text::printable($description, 255, 'The description of an item'), $condition, Text::quantity($quantity, 1, 'The quantity of an item'));
    }
}
