<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Infrastructure\Memory\InMemoryPreorderStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryPreorderStore::class)]
final class InMemoryPreorderStoreTest extends PreorderStoreContract
{
    public function testResetEmptiesIt(): void
    {
        $store = new InMemoryPreorderStore();
        $store->saveRelease(Release::announce('deck', new DateTimeImmutable()));
        $store->savePreorder(Preorder::place('1', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), new DateTimeImmutable()));

        $store->reset();

        self::assertNull($store->findRelease('deck'));
        self::assertNull($store->findPreorder('1'));
    }

    #[Override]
    protected function store(): PreorderStore
    {
        return new InMemoryPreorderStore();
    }
}
