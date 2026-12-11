<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Money\Currency;
use Phil\Money\Money;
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

        $preorder = Preorder::place('1', 'deck', [new PreorderLine('product:pdf', 1, Delivery::OnPurchase), new PreorderLine('product:bôx/2', 3, Delivery::OnRelease)], Money::of(9_007_199_254_740_994, Currency::of('JPY')), new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC')));
        $store->savePreorder($preorder);

        $kept = $store->findPreorder('1');
        self::assertNotNull($kept);
        self::assertSame('deck', $kept->releaseKey);
        self::assertEquals($preorder->lines(), $kept->lines());
        self::assertSame('2026-12-01 10:00:00', $kept->placedAt->format('Y-m-d H:i:s'));
        self::assertSame(PreorderState::Open, $kept->state());
        self::assertNull($kept->closedAt());
        self::assertNull($kept->noticedAt());
        self::assertEquals(Money::of(9_007_199_254_740_994, Currency::of('JPY')), $kept->announcedTotal());

        $preorder->change([new PreorderLine('product:bôx/2', 4, Delivery::OnRelease)], Money::of(9_007_199_254_740_993, Currency::of('JPY')), Money::zero(Currency::of('JPY')));
        $preorder->notice(new DateTimeImmutable('2027-03-01 08:00:00.123456', new DateTimeZone('UTC')));

        $store->savePreorder($preorder);

        $kept = $store->findPreorder('1');
        self::assertNotNull($kept);
        self::assertEquals(Money::of(9_007_199_254_740_993, Currency::of('JPY')), $kept->announcedTotal());
        self::assertSame('2027-03-01 08:00:00.123456', $kept->noticedAt()?->format('Y-m-d H:i:s.u'));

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
            $store->savePreorder(Preorder::place($number, $release, [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at->modify(\sprintf('%+d seconds', $seconds))));
        }

        $closed = Preorder::place('f', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at->modify('-1 day'));
        $closed->withdraw($at);

        $store->savePreorder($closed);

        self::assertSame(['c', 'a', 'b', 'e'], $store->openPreorders('deck', 10));
        self::assertSame(['c', 'a'], $store->openPreorders('deck', 2));
        self::assertSame(['d'], $store->openPreorders('other', 1));
        self::assertSame([], $store->openPreorders('none', 5));
    }

    public function testThePreordersWaitingForTheirNoticeAndThoseNoticed(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));

        foreach (['a' => null, 'b' => '+1 hour', 'c' => null, 'd' => '+2 hours', 'e' => '+1 hour'] as $number => $noticed) {
            $preorder = Preorder::place($number, 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at->modify('+'.\ord($number[0]).' seconds'));

            if (null !== $noticed) {
                $preorder->notice($at->modify($noticed));
            }

            $store->savePreorder($preorder);
        }

        $other = Preorder::place('f', 'other', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
        $other->notice($at);

        $store->savePreorder($other);
        $billed = Preorder::place('g', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
        $billed->notice($at);
        $billed->bill($at);

        $store->savePreorder($billed);
        $withdrawn = Preorder::place('h', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
        $withdrawn->withdraw($at);

        $store->savePreorder($withdrawn);

        self::assertSame(['a', 'c'], $store->unnoticedPreorders('deck', 10));
        self::assertSame(['a'], $store->unnoticedPreorders('deck', 1));
        self::assertSame([], $store->unnoticedPreorders('other', 10));
        self::assertSame(['b', 'd', 'e'], $store->noticedPreorders('deck', $at->modify('+2 hours'), 10));
        self::assertSame(['b', 'e'], $store->noticedPreorders('deck', $at->modify('+1 hour'), 10));
        self::assertSame(['b'], $store->noticedPreorders('deck', $at->modify('+1 hour'), 1));
        self::assertSame([], $store->noticedPreorders('deck', $at->modify('+1 hour -1 microsecond'), 10));
        self::assertSame(['f'], $store->noticedPreorders('other', $at, 10));
    }
}
