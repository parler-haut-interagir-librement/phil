<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Infrastructure\Memory;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Domain\WatchEnd;

/**
 * The watched carts in memory, for tests and benchmarks.
 */
final class InMemoryWatchedCarts implements WatchedCarts
{
    /** @var array<string, WatchedCart> */
    private array $carts = [];

    #[Override]
    public function find(string $orderNumber): ?WatchedCart
    {
        return $this->carts[$orderNumber] ?? null;
    }

    #[Override]
    public function save(WatchedCart $cart): void
    {
        $this->carts[$cart->orderNumber] = $cart;
    }

    #[Override]
    public function remove(string $orderNumber): void
    {
        unset($this->carts[$orderNumber]);
    }

    #[Override]
    public function ofAddress(EmailAddress $address): array
    {
        $carts = array_filter($this->carts, static fn (WatchedCart $cart): bool => $cart->address->equals($address));
        ksort($carts, \SORT_STRING);

        return array_values($carts);
    }

    #[Override]
    public function findByReopenHash(string $hash): ?WatchedCart
    {
        return array_find($this->carts, static fn (WatchedCart $cart): bool => $cart->reopenHash === $hash);
    }

    #[Override]
    public function findByUnsubscribeHash(string $hash): ?WatchedCart
    {
        return array_find($this->carts, static fn (WatchedCart $cart): bool => $cart->unsubscribeHash === $hash);
    }

    #[Override]
    public function due(DateTimeImmutable $idleSince, int $limit): array
    {
        $due = array_filter($this->carts, static fn (WatchedCart $cart): bool => $cart->isOpen() && $cart->lastActivityAt <= $idleSince);
        usort($due, static function (WatchedCart $a, WatchedCart $b): int {
            $byActivity = $a->lastActivityAt <=> $b->lastActivityAt;

            return 0 !== $byActivity ? $byActivity : strcmp($a->orderNumber, $b->orderNumber);
        });

        return \array_slice($due, 0, $limit);
    }

    #[Override]
    public function purgeable(DateTimeImmutable $remindedBefore, int $limit): array
    {
        $purgeable = array_filter(
            $this->carts,
            static fn (WatchedCart $cart): bool => $cart->remindedAt instanceof DateTimeImmutable ? $cart->remindedAt < $remindedBefore : $cart->end instanceof WatchEnd,
        );

        $numbers = array_map(strval(...), array_keys($purgeable));
        sort($numbers, \SORT_STRING);

        return \array_slice($numbers, 0, $limit);
    }

    /**
     * Forgets everything, between two requests of a long-running worker.
     */
    public function reset(): void
    {
        $this->carts = [];
    }
}
