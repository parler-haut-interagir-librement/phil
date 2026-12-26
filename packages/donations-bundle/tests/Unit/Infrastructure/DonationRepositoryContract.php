<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DonationsBundle\Domain\Contract\DonationRepository;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\Tribute;
use Phil\DonationsBundle\Domain\Donation\TributeKind;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What every store of the gifts does, run against each.
 */
abstract class DonationRepositoryContract extends TestCase
{
    abstract protected function repository(): DonationRepository;

    public function testAGiftStoredReadsBackTheSame(): void
    {
        $repository = $this->repository();
        $donation = new Donation(
            'A-1#2',
            'general',
            $this->cad(5_000),
            Frequency::Monthly,
            'A-1',
            'customer-1',
            new DateTimeImmutable('2026-12-01T10:00:00Z'),
            Pledge::idFor('A-1', 'general'),
            new Tribute(TributeKind::Memory, 'Jeanne', 'famille@example.org'),
            'Bravo',
            true,
            true,
            $this->cad(500),
            '2026-1',
        );

        $repository->add($donation);
        $found = $repository->find('A-1#2');

        self::assertInstanceOf(Donation::class, $found);
        self::assertSame('A-1#2', $found->id);
        self::assertSame('general', $found->fund);
        self::assertTrue($found->amount->equals($this->cad(5_000)));
        self::assertSame(Frequency::Monthly, $found->frequency);
        self::assertSame('A-1', $found->orderNumber);
        self::assertSame('customer-1', $found->customer);
        self::assertSame('2026-12-01T10:00:00+00:00', $found->receivedAt->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame(Pledge::idFor('A-1', 'general'), $found->pledge);
        self::assertInstanceOf(Tribute::class, $found->tribute);
        self::assertSame(TributeKind::Memory, $found->tribute->kind);
        self::assertSame('Jeanne', $found->tribute->name);
        self::assertSame('famille@example.org', $found->tribute->notify);
        self::assertSame('Bravo', $found->message);
        self::assertTrue($found->publicMessage);
        self::assertTrue($found->anonymous);
        self::assertSame(500, $found->refunded()->minorUnits);
        self::assertSame('2026-1', $found->taxReceipt());
        self::assertNull($repository->find('A-1#3'));
    }

    public function testAPlainGiftReadsBackTheSame(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 1, 2_000));

        $found = $repository->find('A-1#1');

        self::assertInstanceOf(Donation::class, $found);
        self::assertNull($found->customer);
        self::assertNull($found->pledge);
        self::assertNull($found->tribute);
        self::assertNull($found->message);
        self::assertFalse($found->publicMessage);
        self::assertFalse($found->anonymous);
        self::assertTrue($found->refunded()->isZero());
        self::assertNull($found->taxReceipt());
    }

    public function testAGiftChangedIsStoredAgain(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 1, 2_000));

        $found = $repository->find('A-1#1');
        self::assertInstanceOf(Donation::class, $found);

        $found->refund($this->cad(700));
        $repository->add($found);

        self::assertSame(700, $repository->find('A-1#1')?->refunded()->minorUnits);
        self::assertCount(1, $repository->ofOrder('A-1'));
    }

    public function testTheGiftsOfAnOrderInTheOrderOfItsLines(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 10, 100));
        $repository->add($this->gift('A-1', 2, 100));
        $repository->add($this->gift('A-2', 1, 100));
        $repository->add($this->gift('A-1', 9, 100));

        self::assertSame(['A-1#2', 'A-1#9', 'A-1#10'], array_map(static fn (Donation $donation): string => $donation->id, $repository->ofOrder('A-1')));
        self::assertSame([], $repository->ofOrder('A-3'));
    }

    public function testWhatAFundCollected(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 1, 1_000, at: '2025-01-01T00:00:00Z'));
        $repository->add($this->gift('A-2', 1, 2_000, at: '2026-06-01T00:00:00Z'));
        $repository->add($this->gift('A-3', 1, 4_000, at: '2026-06-01T00:00:00Z', frequency: Frequency::Monthly));
        $repository->add($this->gift('A-4', 1, 8_000, fund: 'drive'));
        $repository->add(new Donation('A-5#1', 'general', Money::of(16_000, Currency::of('USD')), Frequency::OneTime, 'A-5', null, new DateTimeImmutable('2026-06-01T00:00:00Z')));

        $refunded = $this->gift('A-6', 1, 32_000, at: '2026-06-01T00:00:00Z');
        $refunded->refund($this->cad(30_000));

        $repository->add($refunded);

        $cad = Currency::of('CAD');
        self::assertSame(9_000, $repository->collected('general', $cad)->minorUnits);
        self::assertSame('CAD', $repository->collected('general', $cad)->currency->code);
        self::assertSame(8_000, $repository->collected('general', $cad, new DateTimeImmutable('2026-06-01T00:00:00Z'))->minorUnits);
        self::assertSame(0, $repository->collected('general', $cad, new DateTimeImmutable('2026-06-01T00:00:01Z'))->minorUnits);
        self::assertSame(5_000, $repository->collected('general', $cad, null, Frequency::OneTime)->minorUnits);
        self::assertSame(4_000, $repository->collected('general', $cad, new DateTimeImmutable('2026-01-01T00:00:00Z'), Frequency::Monthly)->minorUnits);
        self::assertSame(16_000, $repository->collected('general', Currency::of('USD'))->minorUnits);
        self::assertSame(0, $repository->collected('none', $cad)->minorUnits);
    }

    public function testAGiftIsChangedOnce(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 1, 2_000));

        $changed = $repository->change('A-1#1', function (Donation $donation): void {
            $donation->refund($this->cad(700));
        });

        self::assertSame(700, $changed?->refunded()->minorUnits);
        self::assertSame(700, $repository->find('A-1#1')?->refunded()->minorUnits);
        self::assertNull($repository->change('A-1#2', static fn (): never => self::fail('There is no such gift.')));
    }

    public function testAChangeThatFailsLeavesTheGiftsAsTheyWere(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-1', 1, 2_000));
        $repository->add($this->gift('A-1', 2, 2_000));

        try {
            $repository->changeAll(['A-1#1', 'A-1#2'], function (array $donations): void {
                $donations[0]->refund($this->cad(700));

                throw new RuntimeException('The printer is on fire.');
            });
            self::fail('The exception was kept.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The printer is on fire.', $runtimeException->getMessage());
        }

        self::assertSame(2_000, $repository->find('A-1#1')?->net()->minorUnits);
    }

    public function testSeveralGiftsChangedInTheOrderOfTheirIdentifiers(): void
    {
        $repository = $this->repository();

        foreach ([3, 1, 2] as $position) {
            $repository->add($this->gift('A-1', $position, 2_000));
        }

        $changed = $repository->changeAll(['A-1#3', 'A-1#9', 'A-1#1', 'A-1#3'], function (array $donations): void {
            foreach ($donations as $donation) {
                $donation->refund($this->cad(700));
            }
        });

        self::assertSame(['A-1#1', 'A-1#3'], $this->ids($changed));
        self::assertSame([1_300, 2_000, 1_300], array_map(static fn (Donation $donation): int => $donation->net()->minorUnits, $repository->ofOrder('A-1')));
        self::assertSame([], $repository->changeAll([], static function (): void {
        }));
    }

    public function testAGiftUnknownLeavesNoGapAmongThoseChanged(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-2', 1, 2_000));

        $repository->changeAll(['A-1#1', 'A-2#1'], static function (array $donations): void {
            self::assertSame([0], array_keys($donations));
        });
    }

    public function testTheGiftsOfADonorFromTheOldest(): void
    {
        $repository = $this->repository();

        foreach (['A-1' => 2, 'A-2' => 1, 'A-3' => 4, 'A-4' => 3, 'A-5' => 3] as $order => $day) {
            $repository->add(Gifts::gift($order, at: '2026-12-0'.$day.'T10:00:00Z'));
        }

        self::assertSame(['A-2#1', 'A-1#1', 'A-4#1', 'A-5#1', 'A-3#1'], array_map(static fn (Donation $donation): string => $donation->id, $repository->ofCustomer('customer-1')));
    }

    public function testTheGiftOfATaxReceipt(): void
    {
        $repository = $this->repository();

        foreach (['A-1' => '2026-11-01', 'A-2' => '2026-10-01', 'A-3' => '2026-09-01'] as $order => $day) {
            $repository->add($this->gift($order, 1, 2_000, at: $day));
        }

        $repository->changeAll(['A-1#1', 'A-2#1'], static function (array $donations): void {
            foreach ($donations as $donation) {
                $donation->recordTaxReceipt('2026-7');
            }
        });

        self::assertSame('A-2#1', $repository->ofTaxReceipt('2026-7')?->id);
        self::assertSame('2026-7', $repository->find('A-1#1')?->taxReceipt());
        self::assertNull($repository->ofTaxReceipt('2026-8'));
    }

    public function testTheGiftsWithoutATaxReceipt(): void
    {
        $repository = $this->repository();
        $repository->add($this->gift('A-0', 1, 2_000, at: '2025-12-31T23:59:59Z'));
        $repository->add($this->gift('A-2', 1, 2_000, at: '2026-12-31T23:59:59Z'));
        $repository->add($this->gift('A-1', 1, 2_000, at: '2026-01-01T00:00:00Z'));
        $repository->add($this->gift('A-3', 1, 2_000, at: '2027-01-01T00:00:00Z'));
        $repository->add($this->gift('A-4', 1, 2_000));
        $repository->add($this->gift('A-5', 1, 2_000));
        $repository->change('A-4#1', static fn (Donation $donation) => $donation->recordTaxReceipt('2026-7'));
        $repository->change('A-5#1', function (Donation $donation): void {
            $donation->refund($this->cad(2_000));
        });

        self::assertSame(['A-1#1', 'A-2#1'], $this->ids($repository->withoutTaxReceipt(new DateTimeImmutable('2026-01-01T00:00:00Z'), new DateTimeImmutable('2027-01-01T00:00:00Z'))));
    }

    public function testTheGiftsOfADonor(): void
    {
        $repository = $this->repository();

        foreach (['A-1' => ['ab', '2026-11-01'], 'A-2' => ['ab', '2026-10-01'], 'A-3' => ['AB', '2026-09-01']] as $order => [$customer, $day]) {
            $repository->add(new Donation($order.'#1', 'general', $this->cad(100), Frequency::OneTime, $order, $customer, new DateTimeImmutable($day)));
        }

        self::assertSame(['A-2#1', 'A-1#1'], $this->ids($repository->ofCustomer('ab')));
        self::assertSame(['A-3#1'], $this->ids($repository->ofCustomer('AB')));
        self::assertSame([], $repository->ofCustomer('abc'));
    }

    public function testTheGiftsToTellOf(): void
    {
        $repository = $this->repository();

        foreach (['A-1' => ['Famille@example.org', '2026-11-01'], 'A-2' => ['famille@example.org', '2026-10-01'], 'A-3' => ['autre@example.org', '2026-09-01'], 'A-4' => [null, '2026-09-01']] as $order => [$address, $day]) {
            $repository->add(new Donation($order.'#1', 'general', $this->cad(100), Frequency::OneTime, $order, null, new DateTimeImmutable($day), tribute: new Tribute(TributeKind::Honour, 'Jeanne', $address)));
        }

        self::assertSame(['A-2#1', 'A-1#1'], $this->ids($repository->ofTributeAddress('FAMILLE@example.org')));
        self::assertSame([], $repository->ofTributeAddress(''));

        self::assertSame(2, $repository->forgetTributeAddresses(new DateTimeImmutable('2026-11-01')));
        self::assertSame(['A-1#1'], $this->ids($repository->ofTributeAddress('famille@example.org')));
        self::assertSame('Jeanne', $repository->find('A-2#1')?->tribute?->name);
        self::assertSame(0, $repository->forgetTributeAddresses(new DateTimeImmutable('2026-11-01')));
    }

    /**
     * @param list<Donation> $donations
     *
     * @return list<string>
     */
    private function ids(array $donations): array
    {
        return array_map(static fn (Donation $donation): string => $donation->id, $donations);
    }

    private function gift(string $order, int $position, int $amount, string $fund = 'general', string $at = '2026-12-01T10:00:00Z', Frequency $frequency = Frequency::OneTime): Donation
    {
        return new Donation(Donation::idFor($order, $position), $fund, $this->cad($amount), $frequency, $order, null, new DateTimeImmutable($at), Frequency::Monthly === $frequency ? Pledge::idFor($order, $fund) : null);
    }

    private function cad(int $minor): Money
    {
        return Money::of($minor, Currency::of('CAD'));
    }
}
