<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Application;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Distributions;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\CouponNotSent;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponDeliveries;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\RecordingSender;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\CouponsBundle\Tests\Fixtures\SpyStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Distributions::class)]
final class DistributionsTest extends TestCase
{
    private InMemoryCouponStore $store;

    private InMemoryCouponDeliveries $deliveries;

    private RecordingSender $sender;

    private Distributions $distributions;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('members', 15));

        $this->deliveries = new InMemoryCouponDeliveries();
        $this->sender = new RecordingSender();
        $this->distributions = new Distributions($this->store, new Batches($this->store, new MockClock(Shop::NOW)), $this->sender, $this->deliveries);
    }

    public function testEachPersonGetsTheirOwnCode(): void
    {
        $coupons = $this->distributions->distribute('winter-2026', 'members', ['member-1', 'member-2', 'member-1']);

        self::assertCount(2, $coupons);
        self::assertSame([['member-1', $coupons[0]->code->value], ['member-2', $coupons[1]->code->value]], $this->sender->sent);
        self::assertNotSame($coupons[0]->code->value, $coupons[1]->code->value);
        self::assertEquals(new Terms(1, 'member-1'), $coupons[0]->terms);
        self::assertEquals(new Terms(1, 'member-2'), $coupons[1]->terms);
        self::assertSame('members', $coupons[0]->offer);
        self::assertSame('send:winter-2026:'.hash('sha256', 'member-1'), $coupons[0]->source);
        self::assertEquals($coupons[0], $this->store->find($coupons[0]->code));
    }

    public function testACampaignSentAgainSendsOnlyTheCodesNotSentYet(): void
    {
        $first = $this->distributions->distribute('winter-2026', 'members', ['member-1']);
        $again = $this->distributions->distribute('winter-2026', 'members', ['member-1', 'member-2']);

        self::assertCount(1, $again);
        self::assertSame(['member-1', 'member-2'], array_column($this->sender->sent, 0));
        self::assertTrue($this->deliveries->wasSent($first[0]->code));
        self::assertSame([], $this->distributions->distribute('winter-2026', 'members', ['member-1', 'member-2']));
        self::assertNotEquals($first[0]->code, $this->distributions->distribute('spring-2027', 'members', ['member-1'])[0]->code);
    }

    public function testTheSameCodesAreSentAgainOnlyWhenAsked(): void
    {
        $first = $this->distributions->distribute('winter-2026', 'members', ['member-1']);
        $again = $this->distributions->distribute('winter-2026', 'members', ['member-1', 'member-1'], resend: true);

        self::assertEquals($first, $again);
        self::assertSame([['member-1', $first[0]->code->value], ['member-1', $first[0]->code->value]], $this->sender->sent);
    }

    public function testAFailedSendingKeepsTheCodesDrawnAndResumes(): void
    {
        $distributions = new Distributions($this->store, new Batches($this->store, new MockClock(Shop::NOW)), new RecordingSender('member-2'), $this->deliveries);

        try {
            $distributions->distribute('winter-2026', 'members', ['member-1', 'member-2', 'member-3']);
            self::fail('The sending did not fail.');
        } catch (CouponNotSent $couponNotSent) {
            self::assertSame('member-2 is unreachable.', $couponNotSent->getMessage());
        }

        self::assertInstanceOf(Coupon::class, $this->store->findBySource('send:winter-2026:'.hash('sha256', 'member-2')));
        self::assertNull($this->store->findBySource('send:winter-2026:'.hash('sha256', 'member-3')));
        $rest = $this->distributions->distribute('winter-2026', 'members', ['member-1', 'member-2', 'member-3']);
        self::assertSame($this->store->findBySource('send:winter-2026:'.hash('sha256', 'member-2'))?->code->value, $rest[0]->code->value);
        self::assertSame(['member-2', 'member-3'], array_column($this->sender->sent, 0), 'the one the sending failed on, and those after it');
    }

    public function testSharedCodesServeAnyoneAndKeepTheirTerms(): void
    {
        $terms = new Terms(3, endsAt: Shop::at('2027-01-01 00:00:00 UTC'), label: 'Volunteers', oncePerCustomer: true);
        $coupons = $this->distributions->distribute('volunteers', 'members', ['member-1'], $terms, new CodeFormat('MERCI', 6), false);

        self::assertEquals($terms, $coupons[0]->terms);
        self::assertStringStartsWith('MERCI', $coupons[0]->code->value);
        self::assertSame(11, \strlen($coupons[0]->code->value));
    }

    public function testTheLongestNamesFit(): void
    {
        $campaign = str_repeat('c', 64);
        $recipient = 'M'.str_repeat('-', 127);

        self::assertSame($recipient, $this->distributions->distribute($campaign, 'members', [$recipient])[0]->terms->customer);
        self::assertCount(1, $this->distributions->distribute('a', 'members', ['1']));
    }

    #[TestWith([''])]
    #[TestWith(['Winter'])]
    #[TestWith(['-winter'])]
    #[TestWith(['winter 2026'])]
    #[TestWith(["winter\n"])]
    #[TestWith(['ccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc'])]
    public function testACampaignNameThatCannotBeOneIsRefused(string $campaign): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('A campaign is named by 1 to 64 lowercase letters, digits, ".", "_" and "-".'));

        $this->distributions->distribute($campaign, 'members', ['member-1']);
    }

    #[TestWith([''])]
    #[TestWith(['-member'])]
    #[TestWith(['member 1'])]
    #[TestWith(["member-1\n"])]
    #[TestWith(['membre-é'])]
    #[TestWith(['Mxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'])]
    public function testARecipientThatCannotBeOneIsRefusedBeforeAnyCodeIsDrawn(string $recipient): void
    {
        try {
            $this->distributions->distribute('winter-2026', 'members', ['member-1', $recipient]);
            self::fail('The recipient was taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('A recipient is named by 1 to 128 letters, digits, "_", ".", ":" and "-", starting with a letter or a digit.', $invalidCoupon->getMessage());
        }

        self::assertNull($this->store->findBySource('send:winter-2026:'.hash('sha256', 'member-1')));
        self::assertSame([], $this->sender->sent);
    }

    public function testAnUnknownOfferIsRefusedBeforeAnyCodeIsSent(): void
    {
        $this->distributions->distribute('winter-2026', 'members', ['member-1']);

        try {
            $this->distributions->distribute('winter-2026', 'other', ['member-1']);
            self::fail('The offer was taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('No offer is named other.', $invalidCoupon->getMessage());
        }

        self::assertCount(1, $this->sender->sent);
    }

    public function testEachPersonGetsOneCodeOnly(): void
    {
        $store = new SpyStore();
        $store->addOffer(Offer::percentage('members', 15));

        $distributions = new Distributions($store, new Batches($store, new MockClock(Shop::NOW)), $this->sender, $this->deliveries);

        $distributions->distribute('winter-2026', 'members', ['member-1', 'member-2']);
        $distributions->distribute('winter-2026', 'members', ['member-2', 'member-1']);

        self::assertSame(2, $store->adds);
        self::assertCount(2, $this->sender->sent);
    }

    public function testAnEmptyListIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('A campaign of this format reaches 1 to 10000 people; 0 does not fit.'));

        $this->distributions->distribute('winter-2026', 'members', []);
    }

    public function testAListLongerThanTheFormatAllowsIsRefusedBeforeAnyCodeIsDrawn(): void
    {
        // 4 characters of 25 allow 390 625 codes: a hundredth of them is 3 906 people.
        $format = new CodeFormat('', 4);
        $recipients = array_map(static fn (int $n): string => 'member-'.$n, range(1, $format->batchLimit() + 1));

        try {
            $this->distributions->distribute('winter-2026', 'members', $recipients, format: $format);
            self::fail('The list was taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame(\sprintf('A campaign of this format reaches 1 to %d people; %d does not fit.', $format->batchLimit(), $format->batchLimit() + 1), $invalidCoupon->getMessage());
        }

        self::assertSame([], $this->sender->sent);
        self::assertCount(\count($recipients) - 1, $this->distributions->distribute('winter-2026', 'members', \array_slice($recipients, 1), format: $format));
    }

    public function testAListOfTheLargestBatchIsTaken(): void
    {
        $recipients = array_map(static fn (int $n): string => 'member-'.$n, range(1, Batches::MAX_BATCH + 1));

        try {
            $this->distributions->distribute('winter-2026', 'members', $recipients);
            self::fail('The list was taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('A campaign of this format reaches 1 to 10000 people; 10001 does not fit.', $invalidCoupon->getMessage());
        }

        self::assertSame([], $this->sender->sent);
    }
}
