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
        self::assertNull($kept->noticeRequestedAt());
        self::assertNull($kept->cancellationDueAt());
        self::assertNull($kept->billingDueAt());
        self::assertNull($kept->remindedAt());
        self::assertFalse($kept->remindersStopped());
        self::assertEquals(Money::of(9_007_199_254_740_994, Currency::of('JPY')), $kept->announcedTotal());

        $preorder->change([new PreorderLine('product:bôx/2', 4, Delivery::OnRelease)], Money::of(9_007_199_254_740_993, Currency::of('JPY')), Money::zero(Currency::of('JPY')));
        $preorder->remind(new DateTimeImmutable('2027-02-20 08:00:00.654321', new DateTimeZone('UTC')));
        $preorder->stopReminders();
        $preorder->requestNotice(new DateTimeImmutable('2027-03-01 07:00:00.234567', new DateTimeZone('UTC')));
        $preorder->notice(new DateTimeImmutable('2027-03-01 08:00:00.123456', new DateTimeZone('UTC')));

        $store->savePreorder($preorder);

        $kept = $store->findPreorder('1');
        self::assertNotNull($kept);
        self::assertEquals(Money::of(9_007_199_254_740_993, Currency::of('JPY')), $kept->announcedTotal());
        self::assertSame('2027-03-01 08:00:00.123456', $kept->noticedAt()?->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-03-01 07:00:00.234567', $kept->noticeRequestedAt()?->format('Y-m-d H:i:s.u'));
        self::assertSame('2027-02-20 08:00:00.654321', $kept->remindedAt()?->format('Y-m-d H:i:s.u'));
        self::assertTrue($kept->remindersStopped());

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

        self::assertSame(['a', 'c'], $store->unnoticedPreorders('deck', $at, 10));
        self::assertSame(['a'], $store->unnoticedPreorders('deck', $at, 1));
        self::assertSame([], $store->unnoticedPreorders('other', $at, 10));

        $asked = Preorder::place('i', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
        $asked->requestNotice($at->modify('+1 hour'));

        $store->savePreorder($asked);
        self::assertSame(['a', 'c'], $store->unnoticedPreorders('deck', $at->modify('+1 hour -1 microsecond'), 10));
        self::assertSame(['i', 'a', 'c'], $store->unnoticedPreorders('deck', $at->modify('+1 hour'), 10));
        self::assertSame(['b', 'd', 'e'], $store->noticedPreorders('deck', $at->modify('+2 hours'), 10));
        self::assertSame(['b', 'e'], $store->noticedPreorders('deck', $at->modify('+1 hour'), 10));
        self::assertSame(['b'], $store->noticedPreorders('deck', $at->modify('+1 hour'), 1));
        self::assertSame([], $store->noticedPreorders('deck', $at->modify('+1 hour -1 microsecond'), 10));
        self::assertSame(['f'], $store->noticedPreorders('other', $at, 10));
    }

    public function testTheCancellationsNotConfirmedTheEarliestDueFirst(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
        $place = static fn (string $number, string $release): Preorder => Preorder::place($number, $release, [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);

        foreach (['c' => '+0 seconds', 'b' => '+2 hours', 'a' => '+1 hour', 'd' => '+1 hour'] as $number => $due) {
            $preorder = $place($number, 'deck');
            $preorder->cancel($at);
            $preorder->retryCancellationNotice($at->modify($due));
            $store->savePreorder($preorder);
        }

        $confirmed = $place('e', 'deck');
        $confirmed->cancel($at);
        $confirmed->confirmCancellation();

        $store->savePreorder($confirmed);
        $elsewhere = $place('f', 'other');
        $elsewhere->cancel($at->modify('+123456 microseconds'));

        $store->savePreorder($elsewhere);
        $withdrawn = $place('g', 'deck');
        $withdrawn->withdraw($at);

        $store->savePreorder($withdrawn);
        $store->savePreorder($place('h', 'deck'));

        self::assertSame(['c', 'a', 'd', 'b'], $store->unconfirmedCancellations('deck', $at->modify('+2 hours'), 10));
        self::assertSame(['c', 'a'], $store->unconfirmedCancellations('deck', $at->modify('+2 hours'), 2));
        self::assertSame(['c', 'a', 'd'], $store->unconfirmedCancellations('deck', $at->modify('+1 hour'), 10));
        self::assertSame(['c'], $store->unconfirmedCancellations('deck', $at->modify('+1 hour -1 microsecond'), 10));
        self::assertSame(['f'], $store->unconfirmedCancellations('other', $at->modify('+1 second'), 10));
        self::assertSame('2026-12-01 10:00:00.123456', $store->findPreorder('f')?->cancellationDueAt()?->format('Y-m-d H:i:s.u'));
        self::assertNull($store->findPreorder('e')?->cancellationDueAt());
    }

    public function testTheBillingsNotConfirmedTheEarliestDueFirst(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
        $place = static function (string $number, string $release) use ($at): Preorder {
            $preorder = Preorder::place($number, $release, [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
            $preorder->notice($at);

            return $preorder;
        };

        foreach (['c' => '+0 seconds', 'b' => '+2 hours', 'a' => '+1 hour', 'd' => '+1 hour'] as $number => $due) {
            $preorder = $place($number, 'deck');
            'a' === $number ? $preorder->lapse($at) : $preorder->bill($at);
            $preorder->retryBillingNotice($at->modify($due));
            $store->savePreorder($preorder);
        }

        $confirmed = $place('e', 'deck');
        $confirmed->bill($at);
        $confirmed->confirmBilling();

        $store->savePreorder($confirmed);
        $elsewhere = $place('f', 'other');
        $elsewhere->bill($at->modify('+123456 microseconds'));

        $store->savePreorder($elsewhere);
        $cancelled = $place('g', 'deck');
        $cancelled->cancel($at);

        $store->savePreorder($cancelled);
        $store->savePreorder($place('h', 'deck'));

        self::assertSame(['c', 'a', 'd', 'b'], $store->unconfirmedBillings('deck', $at->modify('+2 hours'), 10));
        self::assertSame(['c', 'a'], $store->unconfirmedBillings('deck', $at->modify('+2 hours'), 2));
        self::assertSame(['c', 'a', 'd'], $store->unconfirmedBillings('deck', $at->modify('+1 hour'), 10));
        self::assertSame(['c'], $store->unconfirmedBillings('deck', $at->modify('+1 hour -1 microsecond'), 10));
        self::assertSame(['f'], $store->unconfirmedBillings('other', $at->modify('+1 second'), 10));
        self::assertSame(['g'], $store->unconfirmedCancellations('deck', $at->modify('+2 hours'), 10));
        self::assertSame('2026-12-01 10:00:00.123456', $store->findPreorder('f')?->billingDueAt()?->format('Y-m-d H:i:s.u'));
        self::assertNull($store->findPreorder('e')?->billingDueAt());
    }

    public function testThePreordersToRemindSinceTheirPlacementOrTheirLastReminder(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2027-01-01 10:00:00', new DateTimeZone('UTC'));
        $place = static fn (string $number, string $release, string $placed): Preorder => Preorder::place($number, $release, [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at->modify($placed));

        $placedLong = $place('a', 'deck', '-10 days');
        $remindedLong = $place('b', 'deck', '-20 days');
        $remindedLong->remind($at->modify('-8 days'));

        $remindedLately = $place('c', 'deck', '-20 days');
        $remindedLately->remind($at->modify('-1 day'));

        $placedLately = $place('d', 'deck', '-2 days');
        $stopped = $place('e', 'deck', '-30 days');
        $stopped->stopReminders();

        $withdrawn = $place('f', 'deck', '-30 days');
        $withdrawn->withdraw($at);

        $elsewhere = $place('g', 'other', '-30 days');
        $placedOnTheDot = $place('h', 'deck', '-7 days');

        foreach ([$placedLong, $remindedLong, $remindedLately, $placedLately, $stopped, $withdrawn, $elsewhere, $placedOnTheDot] as $preorder) {
            $store->savePreorder($preorder);
        }

        $weekAgo = $at->modify('-7 days');
        self::assertSame(['b', 'a', 'h'], $store->remindablePreorders('deck', $weekAgo, 10));
        self::assertSame(['b'], $store->remindablePreorders('deck', $weekAgo, 1));
        self::assertSame(['b', 'a'], $store->remindablePreorders('deck', $weekAgo->modify('-1 microsecond'), 10));
        self::assertSame(['g'], $store->remindablePreorders('other', $weekAgo, 10));
        self::assertSame(['b', 'c', 'a', 'h', 'd'], $store->remindablePreorders('deck', $at, 10));
    }
}
