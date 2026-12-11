<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Domain\ValueObject;

use Phil\TradeInBundle\Domain\Condition;

/**
 * What the shop found of one line once it saw the items: their condition, and how many units it takes, none when it
 * takes none.
 */
final readonly class Inspection
{
    private function __construct(
        public int $line,
        public Condition $condition,
        public int $accepted,
    ) {
    }

    public static function of(int $line, Condition $condition, int $accepted): self
    {
        return new self($line, $condition, Text::quantity($accepted, 0, 'The units accepted of a line'));
    }
}
