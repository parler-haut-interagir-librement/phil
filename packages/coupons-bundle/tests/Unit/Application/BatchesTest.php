<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Tests\Unit\Application;

use Override;
use Phil\CouponsBundle\Application\Batches;
use Phil\CouponsBundle\Domain\Code;
use Phil\CouponsBundle\Domain\CodeFormat;
use Phil\CouponsBundle\Domain\Coupon;
use Phil\CouponsBundle\Domain\Exception\InvalidCoupon;
use Phil\CouponsBundle\Domain\Offer;
use Phil\CouponsBundle\Domain\Terms;
use Phil\CouponsBundle\Infrastructure\Memory\InMemoryCouponStore;
use Phil\CouponsBundle\Tests\Fixtures\Shop;
use Phil\CouponsBundle\Tests\Fixtures\SpyStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Random\Engine;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Batches::class)]
final class BatchesTest extends TestCase
{
    private InMemoryCouponStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryCouponStore();
        $this->store->addOffer(Offer::percentage('partners', 10));
    }

    private function batches(?Engine $engine = null): Batches
    {
        return new Batches($this->store, new MockClock(Shop::NOW), new Randomizer($engine ?? new Mt19937(7)));
    }

    public function testABatchOfDistinctCodesUnderTheSameTerms(): void
    {
        $terms = new Terms(1, label: 'Partner A');
        $coupons = $this->batches()->generate('partners', 50, new CodeFormat('PA', 6), $terms, 'partner-a');

        self::assertCount(50, $coupons);
        self::assertCount(50, array_unique(array_map(static fn (Coupon $coupon): string => $coupon->code->value, $coupons)));

        foreach ($coupons as $coupon) {
            self::assertMatchesRegularExpression('/^PA[ACDEFGHJKMNPQRTUVWXY34679]{6}$/D', $coupon->code->value);
            self::assertSame('partners', $coupon->offer);
            self::assertSame($terms, $coupon->terms);
            self::assertSame('partner-a', $coupon->source);
            self::assertEquals(Shop::at(), $coupon->createdAt);
            self::assertEquals($coupon, $this->store->find($coupon->code));
        }
    }

    public function testTheDefaults(): void
    {
        $coupon = new Batches($this->store, new MockClock(Shop::NOW))->generate('partners', 1)[0];

        self::assertSame(8, \strlen($coupon->code->value));
        self::assertEquals(new Terms(), $coupon->terms);
        self::assertNull($coupon->source);
    }

    public function testACollisionIsDrawnAgain(): void
    {
        $taken = new CodeFormat()->generate(new Randomizer(new Mt19937(7)));
        $this->store->add(Shop::coupon($taken->value));

        $coupon = $this->batches()->generate('partners', 1)[0];

        self::assertFalse($coupon->code->equals($taken));
    }

    public function testEachCollisionIsLookedForOnce(): void
    {
        $store = new SpyStore();
        $store->addOffer(Offer::percentage('partners', 10));

        $engine = new class implements Engine {
            #[Override]
            public function generate(): string
            {
                return "\0\0\0\0\0\0\0\0";
            }
        };
        $store->add(Shop::coupon('AAAAAAAA'));

        try {
            new Batches($store, new MockClock(Shop::NOW), new Randomizer($engine))->generate('partners', 1, new CodeFormat('', 8, 'AB'));
            self::fail('The batch went on.');
        } catch (InvalidCoupon) {
        }

        self::assertSame(10, $store->finds);
        self::assertSame(1, $store->adds);
    }

    public function testTenCollisionsInARowStopTheBatch(): void
    {
        $engine = new class implements Engine {
            public int $calls = 0;

            #[Override]
            public function generate(): string
            {
                ++$this->calls;

                return "\0\0\0\0\0\0\0\0";
            }
        };
        $this->store->add(Shop::coupon('AAAAAAAA'));

        try {
            $this->batches($engine)->generate('partners', 1, new CodeFormat('', 8, 'ABCDEFGHJKMN'));
            self::fail('The batch went on.');
        } catch (InvalidCoupon $invalidCoupon) {
            self::assertSame('10 codes drawn in a row were taken: the format allows too few codes.', $invalidCoupon->getMessage());
        }

        self::assertGreaterThanOrEqual(10, $engine->calls);
        self::assertNull($this->store->find(Code::of('AAAAAAAB')));
    }

    public function testAnUnknownOfferIsRefused(): void
    {
        $this->expectExceptionObject(InvalidCoupon::because('No offer is named winter.'));

        $this->batches()->generate('winter', 1);
    }

    #[TestWith([0, 10_000])]
    #[TestWith([10_001, 10_000])]
    public function testABatchHoldsOneToTenThousandCodes(int $count, int $limit): void
    {
        $this->expectExceptionObject(InvalidCoupon::because(\sprintf('A batch of this format holds 1 to %d codes; %d does not fit.', $limit, $count)));

        $this->batches()->generate('partners', $count);
    }

    public function testABatchNeverFillsMoreThanAHundredthOfItsFormat(): void
    {
        $format = new CodeFormat('', 4, 'ABCDEFGHIJ');

        self::assertCount(100, $this->batches()->generate('partners', 100, $format));

        $this->expectExceptionObject(InvalidCoupon::because('A batch of this format holds 1 to 100 codes; 101 does not fit.'));

        $this->batches()->generate('partners', 101, $format);
    }

    public function testTheLargestBatch(): void
    {
        self::assertCount(10_000, $this->batches()->generate('partners', 10_000));
    }
}
