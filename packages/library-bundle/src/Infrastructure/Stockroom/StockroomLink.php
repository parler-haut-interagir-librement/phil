<?php

declare(strict_types=1);

namespace Phil\LibraryBundle\Infrastructure\Stockroom;

use Closure;
use Override;
use Phil\LibraryBundle\Application\Contract\StockLink;
use Phil\Stockroom\Exception\UnknownStock;
use Phil\Stockroom\Place;
use Phil\Stockroom\Stockroom;
use Phil\StockroomBundle\Infrastructure\Dbal\StockroomTransactions;

/**
 * The stock moves of the loans through `phil/stockroom`: a copy handed over goes out to the loan as its holder, comes
 * back to its item's home, or is recorded lost there, each movement referring to the loan. The member is never named in
 * the stockroom's journal. With the transactions of `phil/stockroom-bundle`, each movement runs in one, the row of its
 * item locked; it joins the loan's transaction when both are on one connection.
 *
 * The item is the one named exactly, else in capitals, the same on every database, whatever its collation folds.
 */
final readonly class StockroomLink implements StockLink
{
    public function __construct(
        private Stockroom $stockroom,
        private ?StockroomTransactions $transactions = null,
    ) {
    }

    #[Override]
    public function out(string $item, string $loan): void
    {
        $this->locked($item, fn (string $item): mixed => $this->stockroom->issue($item, Place::holder($loan), reference: $loan));
    }

    #[Override]
    public function back(string $item, string $loan): void
    {
        $this->locked($item, fn (string $item): mixed => $this->stockroom->giveBack($item, Place::holder($loan), reference: $loan));
    }

    #[Override]
    public function lost(string $item, string $loan): void
    {
        $this->locked($item, fn (string $item): mixed => $this->stockroom->lose($item, Place::holder($loan), reference: $loan));
    }

    /**
     * @param Closure(string): mixed $move
     *
     * @throws UnknownStock when the stockroom has no such item
     */
    private function locked(string $item, Closure $move): void
    {
        $item = $this->known($item);

        if ($this->transactions instanceof StockroomTransactions) {
            $this->transactions->run(static fn (): mixed => $move($item), $item);

            return;
        }

        $move($item);
    }

    private function known(string $item): string
    {
        foreach ([$item, strtoupper($item)] as $candidate) {
            if ($candidate === $this->stockroom->item($candidate)?->id) {
                return $candidate;
            }
        }

        throw UnknownStock::item($item);
    }
}
