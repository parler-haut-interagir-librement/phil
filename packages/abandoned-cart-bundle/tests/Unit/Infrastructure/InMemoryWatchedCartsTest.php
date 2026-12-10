<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\AbandonedCartBundle\Domain\Contract\WatchedCarts;
use Phil\AbandonedCartBundle\Domain\EmailAddress;
use Phil\AbandonedCartBundle\Domain\WatchedCart;
use Phil\AbandonedCartBundle\Infrastructure\Memory\InMemoryWatchedCarts;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryWatchedCarts::class)]
final class InMemoryWatchedCartsTest extends WatchedCartsContract
{
    public function testAResetForgetsEveryCart(): void
    {
        $carts = new InMemoryWatchedCarts();
        $carts->save(new WatchedCart('C-1', EmailAddress::fromString('ann@example.org'), new DateTimeImmutable('2026-12-08T10:00:00Z')));
        $carts->reset();

        self::assertNull($carts->find('C-1'));
    }

    #[Override]
    protected function carts(): WatchedCarts
    {
        return new InMemoryWatchedCarts();
    }
}
