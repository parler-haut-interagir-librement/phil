<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Application;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Application\Imports;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Imports::class)]
final class ImportsTest extends TestCase
{
    private InMemoryCouponStore $store;

    private Imports $imports;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('partners', 10));

        $this->imports = new Imports($this->store, new MockClock(Shop::NOW));
    }

    public function testEachRowGivesACodeWithItsTerms(): void
    {
        $coupons = $this->imports->import('partners', [
            2 => ['code' => ' abcd-2345 ', 'max_uses' => '3', 'customer' => 'member-1', 'first_purchase_only' => '1', 'once_per_customer' => 'true', 'starts_at' => '2026-12-01T00:00:00-05:00', 'ends_at' => '2027-01-01T04:59:59Z', 'label' => ' Partner A '],
            3 => ['code' => 'EFGH2345', 'max_uses' => '', 'customer' => '', 'first_purchase_only' => '0', 'once_per_customer' => 'false', 'starts_at' => '', 'ends_at' => '', 'label' => ''],
            4 => ['code' => 'JKMN2345'],
        ]);

        self::assertCount(3, $coupons);
        self::assertEquals(new Terms(3, 'member-1', true, Shop::at('2026-12-01 05:00:00 UTC'), Shop::at('2027-01-01 04:59:59 UTC'), label: 'Partner A', oncePerCustomer: true), $coupons[0]->terms);
        self::assertSame('ABCD2345', $coupons[0]->code->value);
        self::assertSame('partners', $coupons[0]->offer);
        self::assertEquals(Shop::at(), $coupons[0]->createdAt);
        self::assertNull($coupons[0]->source);
        self::assertEquals(new Terms(), $coupons[1]->terms);
        self::assertEquals(new Terms(), $coupons[2]->terms);
        self::assertEquals($coupons[0], $this->store->find(Code::of('ABCD2345')));
        self::assertEquals($coupons[2], $this->store->find(Code::of('JKMN2345')));
    }

    public function testTheLabelOfTheImportGoesToTheRowsWithoutOne(): void
    {
        $coupons = $this->imports->import('partners', [2 => ['code' => 'ABCD2345', 'label' => 'Own'], 3 => ['code' => 'EFGH2345', 'label' => '']], 'Import 12');

        self::assertSame('Own', $coupons[0]->terms->label);
        self::assertSame('Import 12', $coupons[1]->terms->label);
    }

    public function testAPreparedImportAddsNothing(): void
    {
        $coupons = $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345']]);

        self::assertSame('ABCD2345', $coupons[0]->code->value);
        self::assertNull($this->store->find(Code::of('ABCD2345')));
    }

    public function testOneRefusedRowAddsNoCodeAndEveryRefusalIsNamed(): void
    {
        $this->store->add(Shop::coupon('TAKEN234'));

        try {
            $this->imports->import('partners', [
                2 => ['code' => 'ABCD2345'],
                3 => ['code' => 'abcd 2345'],
                4 => ['code' => 'taken234'],
                5 => ['code' => '<b>'],
                6 => ['code' => 'EFGH2345', 'max_uses' => 'many'],
                7 => ['code' => 'EFGH2346', 'max_uses' => '0'],
                8 => ['code' => 'EFGH2347', 'ends_at' => '2026-12-31'],
                9 => ['code' => 'EFGH2348', 'once_per_customer' => 'yes'],
                10 => ['code' => 'EFGH2349', 'colour' => 'red'],
                11 => ['code' => 'EFGH2350', 'starts_at' => '2027-01-01T00:00:00Z', 'ends_at' => '2026-12-01T00:00:00Z'],
                12 => ['max_uses' => '1'],
            ]);
            self::fail('The rows were imported.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('No code is imported. row 3: The code ABCD2345 is on row 2 already. row 4: A coupon has the code TAKEN234 already. '
                .'row 5: '.$this->reason('<b>').' row 6: max_uses is a whole number, not "many". row 7: A code allows one use or more; 0 does not. '
                .'row 8: ends_at is a date with its offset, such as 2026-12-31T23:59:59-05:00, not "2026-12-31". row 9: once_per_customer is 1 or 0, true or false. '
                .'row 10: The column colour is not one of code, max_uses, customer, first_purchase_only, once_per_customer, starts_at, ends_at, label. '
                .'row 11: A code closes after it opens. row 12: '.$this->reason(''), $invalidCoupon->getMessage());
        }

        self::assertNull($this->store->find(Code::of('ABCD2345')));
    }

    public function testTwentyRefusalsAreNamedAndTheOthersCounted(): void
    {
        $rows = [];

        foreach (range(2, 24) as $number) {
            $rows[$number] = ['code' => 'ABCD2345', 'max_uses' => 'x'];
        }

        try {
            $this->imports->prepare('partners', $rows);
            self::fail('The rows were taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertStringContainsString('row 21: ', $invalidCoupon->getMessage());
            self::assertStringNotContainsString('row 22: ', $invalidCoupon->getMessage());
            self::assertStringEndsWith('not "x". 3 more rows are refused.', $invalidCoupon->getMessage());
        }
    }

    public function testTwentyRefusalsAreAllNamed(): void
    {
        $rows = [];

        foreach (range(2, 21) as $number) {
            $rows[$number] = ['code' => 'ABCD2345', 'max_uses' => 'x'];
        }

        $this->expectExceptionMessageMatches('/row 21: max_uses is a whole number, not "x"\.$/');

        $this->imports->prepare('partners', $rows);
    }

    #[TestWith(['2026-02-30T00:00:00Z'])]
    #[TestWith(['2026-12-31T24:00:00Z'])]
    #[TestWith(['2026-12-31T23:59:59'])]
    #[TestWith(['2026-12-31 23:59:59Z'])]
    #[TestWith(['tomorrow'])]
    #[TestWith(["2026-12-31T23:59\0:59Z"])]
    #[TestWith(['2026-12-31T23:59:59+0500'])]
    #[TestWith(['2026-12-31T23:59:59.5Z'])]
    #[TestWith(['+2026-12-31T23:59:59Z'])]
    public function testADateThatIsNotOneIsRefused(string $date): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('No code is imported. row 2: starts_at is a date with its offset, such as 2026-12-31T23:59:59-05:00, not "%s".', $date)));

        $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345', 'starts_at' => $date]]);
    }

    #[TestWith(['2026-12-31T23:59:59Z', '2026-12-31 23:59:59 UTC'])]
    #[TestWith(['2026-12-31T23:59:59-05:00', '2027-01-01 04:59:59 UTC'])]
    #[TestWith(['2026-12-31T23:59:59+05:30', '2026-12-31 18:29:59 UTC'])]
    public function testADateCarriesItsOffset(string $date, string $utc): void
    {
        self::assertEquals(Shop::at($utc), $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345', 'ends_at' => $date]])[0]->terms->endsAt);
    }

    #[TestWith(['x12'])]
    #[TestWith(['12x'])]
    #[TestWith(['-1'])]
    #[TestWith(['1.5'])]
    public function testAUseCountThatIsNotAWholeNumberIsRefused(string $uses): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('No code is imported. row 2: max_uses is a whole number, not "%s".', $uses)));

        $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345', 'max_uses' => $uses]]);
    }

    public function testTheLargestWholeNumber(): void
    {
        self::assertSame(999_999_999, $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345', 'max_uses' => '999999999']])[0]->terms->maxUses);

        $this->expectExceptionObject(InvalidCoupon::because('No code is imported. row 2: max_uses is a whole number, not "1000000000".'));

        $this->imports->prepare('partners', [2 => ['code' => 'ABCD2345', 'max_uses' => '1000000000']]);
    }

    public function testAnUnknownOfferIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('No offer is named other.'));

        $this->imports->prepare('other', [2 => ['code' => 'ABCD2345']]);
    }

    public function testNoRowIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('The rows hold no code.'));

        $this->imports->prepare('partners', []);
    }

    public function testAnImportHoldsTheLargestBatch(): void
    {
        $rows = (static function (): iterable {
            foreach (range(1, Batches::MAX_BATCH + 1) as $number) {
                yield $number + 1 => ['code' => \sprintf('C%07d', $number)];
            }
        })();

        try {
            $this->imports->prepare('partners', $rows);
            self::fail('The rows were taken.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('An import holds 1 to 10000 codes.', $invalidCoupon->getMessage());
        }

        self::assertCount(Batches::MAX_BATCH, $this->imports->prepare('partners', (static function (): iterable {
            foreach (range(1, Batches::MAX_BATCH) as $number) {
                yield $number + 1 => ['code' => \sprintf('C%07d', $number)];
            }
        })()));
    }

    public function testRefusedRowsCountTowardsTheLargestImport(): void
    {
        $rows = (static function (): iterable {
            foreach (range(1, Batches::MAX_BATCH + 1) as $number) {
                yield $number + 1 => ['code' => 'ABC'];
            }
        })();

        $this->expectExceptionObject(InvalidCoupon::because('An import holds 1 to 10000 codes.'));

        $this->imports->prepare('partners', $rows);
    }

    private function reason(string $code): string
    {
        try {
            Code::of($code);
        } catch (InvalidCoupon $invalidCoupon) {
            return $invalidCoupon->getMessage();
        }

        self::fail('The code was read.');
    }
}
