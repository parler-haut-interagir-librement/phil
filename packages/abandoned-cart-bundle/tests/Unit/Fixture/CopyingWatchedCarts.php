<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;

/**
 * Keeps and gives back copies, as a database does: a change not saved is lost.
 */
final readonly class CopyingWatchedCarts implements WatchedCarts
{
    private InMemoryWatchedCarts $carts;

    public function __construct()
    {
        $this->carts = new InMemoryWatchedCarts();
    }

    #[Override]
    public function find(string $orderNumber): ?WatchedCart
    {
        return $this->copy($this->carts->find($orderNumber));
    }

    #[Override]
    public function save(WatchedCart $cart): void
    {
        $this->carts->save(clone $cart);
    }

    #[Override]
    public function remove(string $orderNumber): void
    {
        $this->carts->remove($orderNumber);
    }

    #[Override]
    public function ofAddress(EmailAddress $address): array
    {
        return array_map(static fn (WatchedCart $cart): WatchedCart => clone $cart, $this->carts->ofAddress($address));
    }

    #[Override]
    public function findByReopenHash(string $hash): ?WatchedCart
    {
        return $this->copy($this->carts->findByReopenHash($hash));
    }

    #[Override]
    public function findByUnsubscribeHash(string $hash): ?WatchedCart
    {
        return $this->copy($this->carts->findByUnsubscribeHash($hash));
    }

    #[Override]
    public function due(DateTimeImmutable $idleSince, int $limit): array
    {
        return array_map(static fn (WatchedCart $cart): WatchedCart => clone $cart, $this->carts->due($idleSince, $limit));
    }

    #[Override]
    public function purgeable(DateTimeImmutable $remindedBefore, int $limit): array
    {
        return $this->carts->purgeable($remindedBefore, $limit);
    }

    private function copy(?WatchedCart $cart): ?WatchedCart
    {
        return $cart instanceof WatchedCart ? clone $cart : null;
    }
}
