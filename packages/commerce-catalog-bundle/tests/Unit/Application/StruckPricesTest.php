<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\CommerceCatalogBundle\Application\StruckPrices;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StruckPrices::class)]
#[CoversClass(ListedProduct::class)]
final class StruckPricesTest extends TestCase
{
    public function testAPriceChargedLongEnoughAndRecentlyIsStruckThrough(): void
    {
        $reference = $this->reference(4_999, '2025-06-01', '2026-03-01');

        self::assertSame($reference, new StruckPrices()->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-15')));
    }

    /**
     * @return iterable<string, array{Money, ?ReferencePrice, string}>
     */
    public static function refusedReferences(): iterable
    {
        $cad = static fn (int $minorUnits): Money => Money::of($minorUnits, Currency::of('CAD'));
        $reference = static fn (int $price, string $from, string $until): ReferencePrice => ReferencePrice::of($cad($price), new DateTimeImmutable($from), new DateTimeImmutable($until));

        yield 'no reference' => [$cad(3_999), null, '2026-03-15'];
        yield 'another currency' => [Money::of(3_999, Currency::of('USD')), $reference(4_999, '2025-06-01', '2026-03-01'), '2026-03-15'];
        yield 'the same price' => [$cad(4_999), $reference(4_999, '2025-06-01', '2026-03-01'), '2026-03-15'];
        yield 'a lower price' => [$cad(5_999), $reference(4_999, '2025-06-01', '2026-03-01'), '2026-03-15'];
        yield 'still to come' => [$cad(3_999), $reference(4_999, '2025-06-01', '2026-03-01'), '2026-02-28'];
        yield 'charged too briefly' => [$cad(3_999), $reference(4_999, '2025-09-15', '2026-03-01'), '2026-03-15'];
        yield 'stopped too long ago' => [$cad(3_999), $reference(4_999, '2024-01-01', '2025-03-01'), '2026-03-15'];
        // Charged for 17 months, but 92 days of them only in the twelve months before the price shown.
        yield 'charged mostly before the window' => [$cad(3_999), $reference(4_999, '2024-01-01', '2025-06-01'), '2026-03-01'];
    }

    #[DataProvider('refusedReferences')]
    public function testAPriceNobodyPaidRecentlyIsNotStruckThrough(Money $shown, ?ReferencePrice $reference, string $at): void
    {
        self::assertNull(new StruckPrices()->strike($shown, $reference, new DateTimeImmutable($at)));
    }

    public function testTheBoundsAreIncluded(): void
    {
        $struck = new StruckPrices(minimumDays: 28, windowDays: 42);
        $reference = $this->reference(4_999, '2026-02-01', '2026-03-01');

        self::assertSame($reference, $struck->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-01')));
        self::assertSame($reference, $struck->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-15')));
        self::assertNull($struck->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-15 00:00:01')));
        self::assertNull(new StruckPrices(minimumDays: 29, windowDays: 42)->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-01')));
        self::assertSame($reference, $struck->strike($this->cad(4_998), $reference, new DateTimeImmutable('2026-03-01')));
    }

    public function testOneDayIsEnoughForEachBound(): void
    {
        $struck = new StruckPrices(minimumDays: 1, windowDays: 1);
        $reference = $this->reference(4_999, '2026-02-28', '2026-03-01');

        self::assertSame($reference, $struck->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-01')));
        self::assertNull($struck->strike($this->cad(3_999), $reference, new DateTimeImmutable('2026-03-01 00:00:01')));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function invalidDays(): iterable
    {
        yield 'no minimum' => [0, 365];
        yield 'no window' => [180, 0];
        yield 'a window shorter than the minimum' => [180, 179];
    }

    #[DataProvider('invalidDays')]
    public function testTheDaysMustLeaveRoomForAReference(int $minimumDays, int $windowDays): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('A reference price is charged for 1 day at least, within a window as long at least.');

        new StruckPrices($minimumDays, $windowDays);
    }

    public function testAProductStrikesItsBasePriceUntilTheReductionStarted(): void
    {
        $product = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', $this->cad(4_999), 'goods', new DateTimeImmutable('2026-01-01'));
        $struck = new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2026-11-28'), new DateTimeImmutable('2026-11-27'));

        self::assertEquals($this->reference(4_999, '2026-01-01', '2026-11-27'), $struck);
        self::assertNull(new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2026-11-28')));
    }

    public function testAProductStrikesThePriceItRecordedBeforeItsBasePrice(): void
    {
        $product = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', $this->cad(4_999), 'goods', new DateTimeImmutable('2025-01-01'));
        $product->reprice($this->cad(3_999), new DateTimeImmutable('2025-09-01'));

        self::assertEquals($this->reference(4_999, '2025-01-01', '2025-09-01'), new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2025-09-02')));
        // The base price was charged a single day before the reduction: the reference recorded before it is struck.
        self::assertEquals($this->reference(4_999, '2025-01-01', '2025-09-01'), new StruckPrices()->of($product, $this->cad(2_999), new DateTimeImmutable('2025-09-03'), new DateTimeImmutable('2025-09-02')));
    }

    /**
     * The base price charged until the reduction is the price the buyer last saw: it wins over an older reference.
     */
    public function testTheBasePriceUntilTheReductionWinsOverTheReferenceBeforeIt(): void
    {
        $product = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', $this->cad(5_999), 'goods', new DateTimeImmutable('2025-01-01'));
        $product->reprice($this->cad(4_999), new DateTimeImmutable('2025-07-01'));

        self::assertEquals($this->reference(4_999, '2025-07-01', '2025-12-29'), new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2025-12-30'), new DateTimeImmutable('2025-12-29')));
        self::assertEquals($this->reference(5_999, '2025-01-01', '2025-07-01'), new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2025-12-30')));
    }

    public function testASuggestedRetailPriceIsNeverStruckThrough(): void
    {
        $product = Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', $this->cad(3_999), 'goods');
        $product->suggestRetailPrice($this->cad(5_999));

        self::assertNull(new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2026-03-02'), new DateTimeImmutable('2026-03-01')));
    }

    /**
     * A list reads the product without its entity: the same price is struck through beside it as beside the product.
     */
    public function testAListedProductStrikesWhatItsProductWould(): void
    {
        $listed = static fn (int $price, ?string $pricedSince, ?ReferencePrice $reference): ListedProduct => new ListedProduct(
            'DICE-D20',
            ProductKind::Physical,
            'Dé à 20 faces',
            Money::of($price, Currency::of('CAD')),
            'goods',
            Offer::full(),
            pricedSince: null === $pricedSince ? null : new DateTimeImmutable($pricedSince),
            referencePrice: $reference,
        );
        $product = $listed(4_999, '2025-07-01', $this->reference(5_999, '2025-01-01', '2025-07-01'));

        self::assertEquals($this->reference(4_999, '2025-07-01', '2025-12-29'), new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2025-12-30'), new DateTimeImmutable('2025-12-29')));
        self::assertEquals($this->reference(5_999, '2025-01-01', '2025-07-01'), new StruckPrices()->of($product, $this->cad(3_999), new DateTimeImmutable('2025-12-30')));
        self::assertNull(new StruckPrices()->of($listed(4_999, null, null), $this->cad(3_999), new DateTimeImmutable('2025-12-30'), new DateTimeImmutable('2025-12-29')));
        self::assertNull($listed(0, '2025-07-01', null)->basePriceUntil(new DateTimeImmutable('2025-12-29')));
        self::assertNull($product->basePriceUntil(new DateTimeImmutable('2025-07-01')));
    }

    private function reference(int $price, string $from, string $until): ReferencePrice
    {
        return ReferencePrice::of($this->cad($price), new DateTimeImmutable($from), new DateTimeImmutable($until));
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
