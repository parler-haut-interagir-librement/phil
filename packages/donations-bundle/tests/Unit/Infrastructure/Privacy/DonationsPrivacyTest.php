<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure\Privacy;

use ArrayObject;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\DonationsBundle\Application\Port\PledgeBilling;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Infrastructure\Doctrine\DbalPledges;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;
use Phil\DonationsBundle\Infrastructure\Privacy\DonationsPrivacy;
use Phil\DonationsBundle\Infrastructure\Privacy\TributeAddressPurger;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\DonationsBundle\Tests\Unit\Infrastructure\SqliteConnection;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Retention\PurgeOrder;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DonationsPrivacy::class)]
#[CoversClass(TributeAddressPurger::class)]
final class DonationsPrivacyTest extends TestCase
{
    private InMemoryDonations $donations;

    private InMemoryPledges $pledges;

    #[Override]
    protected function setUp(): void
    {
        $this->donations = new InMemoryDonations();
        $this->pledges = new InMemoryPledges();

        $gift = Gifts::gift(tribute: new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org'), monthly: true, message: 'Merci');
        $gift->refund(Gifts::money(500));
        $gift->recordTaxReceipt('2026-1');

        $this->donations->add($gift);
        $this->donations->add(Gifts::gift('A-2', customer: 'customer-2'));

        $this->pledges->add(Gifts::pledge());
        $this->pledges->add(Gifts::pledge('A-2', 'customer-2'));
    }

    public function testTheDataOfADonor(): void
    {
        $data = $this->privacy()->export(DataSubject::fromString('customer-1'));

        self::assertSame([
            'donations' => [[
                'id' => 'A-1#1',
                'fund' => 'general',
                'amount' => '25.00',
                'refunded' => '5.00',
                'currency' => 'CAD',
                'frequency' => 'monthly',
                'received_at' => '2026-12-01T10:00:00+00:00',
                'tribute' => 'memory',
                'tribute_name' => 'Jeanne',
                'tribute_notify' => 'famille@example.org',
                'message' => 'Merci',
                'public_message' => false,
                'anonymous' => false,
                'tax_receipt' => '2026-1',
            ]],
            'pledges' => [[
                'id' => Pledge::idFor('A-1', 'general'),
                'fund' => 'general',
                'amount' => '25.00',
                'currency' => 'CAD',
                'status' => 'active',
                'started_at' => '2026-01-15T10:00:00+00:00',
                'cancelled_at' => null,
                'charges' => 1,
                'anonymous' => false,
            ]],
        ], $data);
        self::assertSame([], $this->privacy()->export(DataSubject::fromString('customer-3')));
        self::assertSame('donations', $this->privacy()->module()->value);
    }

    public function testAGiftWithoutATributeAndAPledgeCancelled(): void
    {
        $pledge = Gifts::pledge('A-2', 'customer-2');
        $pledge->cancel(new DateTimeImmutable('2026-02-01T00:00:00Z'));

        $this->pledges->add($pledge);
        $data = $this->privacy()->export(DataSubject::fromString('customer-2'));

        self::assertIsArray($data['donations']);
        self::assertIsArray($data['donations'][0] ?? null);
        self::assertSame([null, null, null], [$data['donations'][0]['tribute'], $data['donations'][0]['tribute_name'], $data['donations'][0]['tribute_notify']]);
        self::assertIsArray($data['pledges']);
        self::assertIsArray($data['pledges'][0] ?? null);
        self::assertSame('2026-02-01T00:00:00+00:00', $data['pledges'][0]['cancelled_at']);
    }

    /**
     * Neither who gave nor how much: these are the donor's.
     */
    public function testTheDataOfThePersonToTell(): void
    {
        self::assertSame(
            ['notices_to_send' => [['address' => 'famille@example.org', 'name' => 'Jeanne', 'received_at' => '2026-12-01T10:00:00+00:00']]],
            $this->privacy()->export(DataSubject::fromString('famille@example.org')),
        );
    }

    public function testADonorIsErased(): void
    {
        $report = $this->privacy()->erase(DataSubject::fromString('customer-1'));

        self::assertSame(['phil_donation' => ErasureEffect::Redacted, 'phil_donation_pledge' => ErasureEffect::Redacted], $report->effects);
        $donation = $this->donations->find('A-1#1');
        self::assertSame([null, null, null, 2_000, '2026-1'], [$donation?->customer, $donation?->tribute, $donation?->message, $donation?->net()->minorUnits, $donation?->taxReceipt()]);
        $pledge = $this->pledges->find(Pledge::idFor('A-1', 'general'));
        self::assertSame([null, PledgeStatus::Cancelled], [$pledge?->customer, $pledge?->status()]);
        self::assertEquals(new DateTimeImmutable('2026-12-24T10:00:00Z'), $pledge?->cancelledAt());
        self::assertSame('customer-2', $this->donations->find('A-2#1')?->customer);
        self::assertSame(PledgeStatus::Active, $this->pledges->find(Pledge::idFor('A-2', 'general'))?->status());
    }

    public function testThePersonToTellIsErasedAlone(): void
    {
        $this->privacy()->erase(DataSubject::fromString('famille@example.org'));

        $donation = $this->donations->find('A-1#1');
        self::assertSame('customer-1', $donation?->customer);
        self::assertEquals(new Tribute(TributeKind::Memory, 'Jeanne'), $donation->tribute);
    }

    /**
     * What ends the billing is committed before the pledge forgets who gives: cut short, the erasure finds it again.
     */
    public function testAnErasureCutShortIsTakenUpAgain(): void
    {
        $closed = [];
        $billing = self::createStub(PledgeBilling::class);
        $billing->method('close')->willReturnCallback(static function (Pledge $pledge, DateTimeImmutable $at) use (&$closed): void {
            $closed[] = [$pledge->id, $at->format('Y-m-d')];
        });
        $database = new ArrayObject(['down' => true]);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::exactly(2))->method('flush')->willReturnCallback(static function () use ($database): void {
            if (true === $database['down']) {
                throw new RuntimeException('The database went away.');
            }
        });
        // As a database gives them: each read is another object.
        $pledges = new DbalPledges(SqliteConnection::withTables());
        $pledges->add(Gifts::pledge());

        $privacy = new DonationsPrivacy($this->donations, $pledges, new MockClock('2026-12-24T10:00:00Z'), $billing, $manager);

        try {
            $privacy->erase(DataSubject::fromString('customer-1'));
            self::fail('The failure was kept.');
        } catch (RuntimeException) {
            self::assertCount(1, $pledges->ofCustomer('customer-1'));
        }

        $database['down'] = false;
        $privacy->erase(DataSubject::fromString('customer-1'));

        $id = Pledge::idFor('A-1', 'general');
        self::assertSame([[$id, '2026-12-24'], [$id, '2026-12-24']], $closed);
        self::assertNull($pledges->find($id)?->customer);
    }

    public function testTheAddressesAreDroppedAfterTheirTime(): void
    {
        $purger = new TributeAddressPurger($this->donations);

        self::assertSame('phil_donation.tribute_notify', $purger->store());
        self::assertSame(0, $purger->purge(new PurgeOrder('notices', $purger->store(), new DateTimeImmutable('2026-12-01T10:00:00Z'))));
        self::assertSame(1, $purger->purge(new PurgeOrder('notices', $purger->store(), new DateTimeImmutable('2026-12-01T10:00:01Z'))));
        self::assertSame([], array_filter($this->donations->ofCustomer('customer-1'), static fn (Donation $donation): bool => null !== $donation->tribute?->notify));
    }

    private function privacy(): DonationsPrivacy
    {
        return new DonationsPrivacy($this->donations, $this->pledges, new MockClock('2026-12-24T10:00:00Z'));
    }
}
