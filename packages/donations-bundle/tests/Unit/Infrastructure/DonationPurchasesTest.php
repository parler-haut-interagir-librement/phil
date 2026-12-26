<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Event\DonationReceived;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationPurchases;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationPurchases::class)]
#[CoversClass(DonationReceived::class)]
final class DonationPurchasesTest extends TestCase
{
    private CommerceFixture $commerce;

    private InMemoryDonations $donations;

    private RecordingDispatcher $events;

    private DonationPurchases $purchases;

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new CommerceFixture();
        $this->donations = new InMemoryDonations();
        $this->events = new RecordingDispatcher();
        $this->purchases = new DonationPurchases($this->commerce, $this->donations, $this->commerce->pledges, $this->events);
    }

    public function testAOneTimeGiftWithWhatTheDonorChose(): void
    {
        $this->commerce->order('A-1', [
            'donation_tip:general' => ['amount' => '250'],
            'donation:general:one_time' => [
                'amount' => '2500',
                'tribute' => 'memory',
                'tribute_name' => 'Jeanne',
                'tribute_notify' => 'famille@example.org',
                'message' => 'Merci',
                'message_visibility' => 'public',
                'anonymous' => 'yes',
            ],
        ], 'customer-1');

        $recorded = ($this->purchases)($this->paid('A-1'));

        self::assertCount(1, $recorded);
        $donation = $recorded[0];
        self::assertSame('A-1#2', $donation->id);
        self::assertSame('general', $donation->fund);
        self::assertTrue($donation->amount->equals(Money::of(2_500, Currency::of('CAD'))));
        self::assertSame(Frequency::OneTime, $donation->frequency);
        self::assertSame('A-1', $donation->orderNumber);
        self::assertSame('customer-1', $donation->customer);
        self::assertSame('2026-12-01T10:00:00+00:00', $donation->receivedAt->format(\DATE_ATOM));
        self::assertNull($donation->pledge);
        self::assertSame(TributeKind::Memory, $donation->tribute?->kind);
        self::assertSame('Jeanne', $donation->tribute->name);
        self::assertSame('famille@example.org', $donation->tribute->notify);
        self::assertSame('Merci', $donation->message);
        self::assertTrue($donation->publicMessage);
        self::assertTrue($donation->anonymous);
        self::assertSame($donation, $this->donations->find('A-1#2'));
        self::assertEquals([new DonationReceived('A-1#2', 'general', 'A-1', null, false, new DateTimeImmutable('2026-12-01T10:00:00Z'))], $this->events->dispatched);
        $received = $this->events->dispatched[0];
        self::assertInstanceOf(DonationReceived::class, $received);
        self::assertEquals($donation->receivedAt, $received->occurredAt());
    }

    public function testWhatTheDonorLeftOut(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'message_visibility' => 'private']]);

        $donation = ($this->purchases)($this->paid('A-1'))[0];

        self::assertNull($donation->customer);
        self::assertNull($donation->tribute);
        self::assertNull($donation->message);
        self::assertFalse($donation->publicMessage);
        self::assertFalse($donation->anonymous);
    }

    public function testANameWithoutAnAddressIsATributeNobodyIsToldOf(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'tribute_name' => 'Jeanne']]);

        $tribute = ($this->purchases)($this->paid('A-1'))[0]->tribute;

        self::assertSame(TributeKind::Honour, $tribute?->kind);
        self::assertSame('Jeanne', $tribute->name);
        self::assertNull($tribute->notify);
    }

    public function testALaterChargeIsStoredAgain(): void
    {
        $pledge = static fn (): Pledge => new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(1_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-11-01T10:00:00Z'));
        $this->commerce->pledges->add($pledge());
        $pledges = new DbalPledges(SqliteConnection::withTables());
        $pledges->add($pledge());

        $this->commerce->order('B-1', ['donation:general:monthly:'.Pledge::idFor('A-1', 'general') => ['amount' => '1500']]);

        new DonationPurchases($this->commerce, $this->donations, $pledges)($this->paid('B-1'));

        self::assertSame(2, $pledges->find(Pledge::idFor('A-1', 'general'))?->charges());
    }

    public function testANameWithoutItsKindIsNoTribute(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute_name' => 'Jeanne']]);

        self::assertNull(($this->purchases)($this->paid('A-1'))[0]->tribute);
    }

    public function testAnAddressThatIsNoneIsLeftOut(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'tribute_name' => 'Jeanne', 'tribute_notify' => 'jeanne']]);

        $tribute = ($this->purchases)($this->paid('A-1'))[0]->tribute;

        self::assertSame('Jeanne', $tribute?->name);
        self::assertNull($tribute->notify);
    }

    public function testANamePaddedIsNoTribute(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'tribute_name' => ' Jeanne', 'tribute_notify' => 'jeanne']]);

        self::assertNull(($this->purchases)($this->paid('A-1'))[0]->tribute);
    }

    public function testANameThatWouldMakeALinkIsKeptWithASpace(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500', 'tribute' => 'honour', 'tribute_name' => 'J.Robert de example.com', 'tribute_notify' => 'jeanne@example.org']]);

        self::assertEquals(new Tribute(TributeKind::Honour, 'J. Robert de example. com', 'jeanne@example.org'), ($this->purchases)($this->paid('A-1'))[0]->tribute);
    }

    public function testTheQuantityMultipliesTheAmount(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500']], quantity: 3);

        self::assertSame(7_500, ($this->purchases)($this->paid('A-1'))[0]->amount->minorUnits);
    }

    public function testTheFirstMonthlyGiftOpensItsPledge(): void
    {
        $this->commerce->order('A-1', ['donation:general:monthly' => ['amount' => '1500']], 'customer-1');

        $donation = ($this->purchases)($this->paid('A-1'))[0];
        $id = Pledge::idFor('A-1', 'general');

        self::assertSame(Frequency::Monthly, $donation->frequency);
        self::assertSame($id, $donation->pledge);
        $pledge = $this->commerce->pledges->find($id);
        self::assertSame('general', $pledge?->fund);
        self::assertSame(1_500, $pledge->amount->minorUnits);
        self::assertSame('customer-1', $pledge->customer);
        self::assertSame('2026-12-01T10:00:00+00:00', $pledge->startedAt->format(\DATE_ATOM));
        self::assertEquals([new DonationReceived('A-1#1', 'general', 'A-1', $id, true, new DateTimeImmutable('2026-12-01T10:00:00Z'))], $this->events->dispatched);
    }

    public function testAnAnonymousFirstGiftMakesEveryMonthAnonymous(): void
    {
        $this->commerce->order('A-1', ['donation:general:monthly' => ['amount' => '1500', 'anonymous' => 'yes']], 'customer-1');
        ($this->purchases)($this->paid('A-1'));
        $this->commerce->order('B-1', ['donation:general:monthly:'.Pledge::idFor('A-1', 'general') => ['amount' => '1500']]);

        $donation = ($this->purchases)($this->paid('B-1'))[0];

        self::assertTrue($donation->anonymous);
        self::assertSame('customer-1', $donation->customer, 'The donor is the one of the pledge.');
    }

    public function testAPledgeAlreadyOpenedIsNotOpenedAgain(): void
    {
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(9_900, Currency::of('CAD')), null, new DateTimeImmutable('2026-01-01T00:00:00Z'));
        $this->commerce->pledges->add($pledge);
        $this->commerce->order('A-1', ['donation:general:monthly' => ['amount' => '1500']]);

        ($this->purchases)($this->paid('A-1'));

        self::assertEquals($pledge, $this->commerce->pledges->find($pledge->id));
        self::assertEquals([new DonationReceived('A-1#1', 'general', 'A-1', $pledge->id, false, new DateTimeImmutable('2026-12-01T10:00:00Z'))], $this->events->dispatched);
    }

    public function testALaterChargeMovesThePledgeOn(): void
    {
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(1_500, Currency::of('CAD')), 'customer-1', new DateTimeImmutable('2026-11-01T10:00:00Z'));
        $this->commerce->pledges->add($pledge);
        $this->commerce->order('B-1', ['donation:general:monthly:'.$pledge->id => ['amount' => '1500']], 'customer-1');

        $donation = ($this->purchases)($this->paid('B-1'))[0];

        self::assertSame($pledge->id, $donation->pledge);
        $charged = $this->commerce->pledges->find($pledge->id);
        self::assertSame(2, $charged?->charges());
        self::assertSame('2027-01-01', $charged->nextDueAt()->format('Y-m-d'));
        self::assertEquals([new DonationReceived('B-1#1', 'general', 'B-1', $pledge->id, false, new DateTimeImmutable('2026-12-01T10:00:00Z'))], $this->events->dispatched);
    }

    public function testALaterChargeOfAPledgeGoneIsStillAGift(): void
    {
        $pledge = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(1_500, Currency::of('CAD')), null, new DateTimeImmutable('2026-11-01T10:00:00Z'));
        $this->commerce->pledges->add($pledge);
        $this->commerce->order('B-1', ['donation:general:monthly:'.$pledge->id => ['amount' => '1500']]);

        $store = new InMemoryPledges();
        $purchases = new DonationPurchases($this->commerce, $this->donations, $store);

        $donation = $purchases($this->paid('B-1'))[0];

        self::assertSame($pledge->id, $donation->pledge);
        self::assertNull($store->find($pledge->id));
    }

    public function testALaterChargeIsOfWhoPaidIt(): void
    {
        $pledge = Gifts::pledge();
        $this->commerce->pledges->add($pledge);
        $this->commerce->order('B-1', ['donation:general:monthly:'.$pledge->id => ['amount' => '2500']], 'customer-2');

        self::assertSame('customer-2', ($this->purchases)($this->paid('B-1'))[0]->customer);
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('foreignLines')]
    public function testALineWithoutAFundOrAnAmountIsNoGift(string $reference, array $options): void
    {
        $this->commerce->foreign('A-1', $reference, $options);

        self::assertSame([], ($this->purchases)($this->paid('A-1')));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function foreignLines(): iterable
    {
        yield 'no frequency' => ['donation:general', ['amount' => '2500']];
        yield 'no amount' => ['donation:general:one_time', []];
    }

    public function testRecordingTheSameOrderAgainRecordsNothing(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500'], 'donation:general:monthly' => ['amount' => '1500']]);

        self::assertCount(2, ($this->purchases)($this->paid('A-1')));
        self::assertSame([], ($this->purchases)($this->paid('A-1')));
        self::assertCount(2, $this->events->dispatched);
        self::assertCount(2, $this->donations->ofOrder('A-1'));
    }

    public function testAGiftAlreadyRecordedLeavesTheOthers(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500'], 'donation:drive:one_time' => ['amount' => '1500']]);
        $this->donations->add(new Donation('A-1#1', 'general', Money::of(2_500, Currency::of('CAD')), Frequency::OneTime, 'A-1', null, new DateTimeImmutable()));

        self::assertSame(['A-1#2'], array_map(static fn (Donation $donation): string => $donation->id, ($this->purchases)($this->paid('A-1'))));
    }

    public function testWithoutADispatcher(): void
    {
        $this->commerce->order('A-1', ['donation:general:one_time' => ['amount' => '2500']]);

        self::assertCount(1, new DonationPurchases($this->commerce, $this->donations, $this->commerce->pledges)($this->paid('A-1')));
    }

    public function testAnUnknownOrderRecordsNothing(): void
    {
        self::assertSame([], ($this->purchases)($this->paid('A-9')));
    }

    private function paid(string $order): OrderPurchased
    {
        return new OrderPurchased($order, null, null, Money::of(0, Currency::of('CAD')), new DateTimeImmutable('2026-12-01T10:00:00Z'));
    }
}
