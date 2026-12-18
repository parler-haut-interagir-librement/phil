<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Claim;

use Phil\Money\Money;

/**
 * The part of a claim that goes to one account or one category. A list of them rather than an array keyed by code,
 * whose numeric codes, such as an account 5100, PHP would turn into integers.
 */
final readonly class Subtotal
{
    public function __construct(
        public string $code,
        public Money $amount,
    ) {
    }

    /**
     * @param array<array-key, Money> $amounts by code
     *
     * @return list<self> by code
     */
    public static function of(array $amounts): array
    {
        $subtotals = [];

        foreach ($amounts as $code => $amount) {
            $subtotals[] = new self((string) $code, $amount);
        }

        usort($subtotals, static fn (self $a, self $b): int => strcmp($a->code, $b->code));

        return $subtotals;
    }
}
