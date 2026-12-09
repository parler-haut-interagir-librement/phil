<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps, whatever it keeps it in.
 */
abstract class PreorderStoreContract extends TestCase
{
    abstract protected function store(): PreorderStore;

    public function testAReleaseIsKeptAndWrittenOver(): void
    {
        $store = $this->store();
        self::assertNull($store->findRelease('deck'));

        $release = Release::announce('deck', new DateTimeImmutable('2027-03-01 12:00:00.250000', new DateTimeZone('America/Montreal')), new DateTimeImmutable('2027-02-01 00:00:00', new DateTimeZone('UTC')));
        $store->saveRelease($release);

        $kept = $store->findRelease('deck');
        self::assertNotNull($kept);
        self::assertSame(ReleaseState::Announced, $kept->state());
        self::assertSame($release->expectedOn()->getTimestamp(), $kept->expectedOn()->getTimestamp());
        self::assertSame('250000', $kept->expectedOn()->format('u'));
        self::assertSame($release->locksAt()?->getTimestamp(), $kept->locksAt()?->getTimestamp());
        self::assertNull($kept->releasedAt());

        $release->release(new DateTimeImmutable('2027-03-01 13:00:00', new DateTimeZone('UTC')));
        $store->saveRelease($release);
        $store->saveRelease($release);

        $kept = $store->findRelease('deck');
        self::assertSame(ReleaseState::Released, $kept?->state());
        self::assertSame('2027-03-01 13:00:00', $kept->releasedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($store->findRelease('other'));
    }

    public function testAPreorderIsKeptAndWrittenOver(): void
    {
        $store = $this->store();
        self::assertNull($store->findPreorder('1'));

        $preorder = Preorder::place('1', 'deck', [new PreorderLine('product:pdf', 1, Delivery::OnPurchase), new PreorderLine('product:bôx/2', 3, Delivery::OnRelease)], new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC')));
        $store->savePreorder($preorder);

        $kept = $store->findPreorder('1');
        self::assertNotNull($kept);
        self::assertSame('deck', $kept->releaseKey);
        self::assertEquals($preorder->lines(), $kept->lines());
        self::assertSame('2026-12-01 10:00:00', $kept->placedAt->format('Y-m-d H:i:s'));
        self::assertSame(PreorderState::Open, $kept->state());
        self::assertNull($kept->closedAt());

        $preorder->bill(new DateTimeImmutable('2027-03-01 09:00:00', new DateTimeZone('UTC')));
        $store->savePreorder($preorder);
        $store->savePreorder($preorder);

        $kept = $store->findPreorder('1');
        self::assertSame(PreorderState::Billed, $kept?->state());
        self::assertSame('2027-03-01 09:00:00', $kept->closedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($store->findPreorder('2'));
    }

    public function testTheOpenPreordersOfAReleaseTheEarliestFirst(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));

        foreach ([['b', 0, 'deck'], ['a', 0, 'deck'], ['c', -60, 'deck'], ['d', 60, 'other'], ['e', 30, 'deck']] as [$number, $seconds, $release]) {
            $store->savePreorder(Preorder::place($number, $release, [new PreorderLine('x', 1, Delivery::OnRelease)], $at->modify(\sprintf('%+d seconds', $seconds))));
        }

        $closed = Preorder::place('f', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], $at->modify('-1 day'));
        $closed->withdraw($at);

        $store->savePreorder($closed);

        self::assertSame(['c', 'a', 'b', 'e'], $store->openPreorders('deck', 10));
        self::assertSame(['c', 'a'], $store->openPreorders('deck', 2));
        self::assertSame(['d'], $store->openPreorders('other', 1));
        self::assertSame([], $store->openPreorders('none', 5));
    }
}
