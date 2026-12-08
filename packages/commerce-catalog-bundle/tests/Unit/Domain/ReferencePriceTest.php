<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ReferencePrice;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionObject;

#[CoversClass(ReferencePrice::class)]
#[CoversClass(Product::class)]
final class ReferencePriceTest extends TestCase
{
    public function testAReferencePriceIsAPriceChargedOverAPeriod(): void
    {
        $reference = ReferencePrice::of($this->cad(4_999), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-01'));

        self::assertSame(4_999, $reference->price->minorUnits);
        self::assertEquals(new DateTimeImmutable('2026-01-01'), $reference->chargedFrom);
        self::assertEquals(new DateTimeImmutable('2026-03-01'), $reference->chargedUntil);
    }

    public function testAFreeReferencePriceIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('A reference price is more than zero.');

        ReferencePrice::of(Money::zero(Currency::of('CAD')), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-01'));
    }

    public function testAPeriodWithoutDurationIsRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('A reference price was charged until a moment after it was first charged.');

        ReferencePrice::of($this->cad(4_999), new DateTimeImmutable('2026-03-01'), new DateTimeImmutable('2026-03-01'));
    }

    public function testADatedRepriceRecordsThePriceItReplaces(): void
    {
        $product = $this->product(new DateTimeImmutable('2026-01-01'));
        $product->reprice($this->cad(3_999), new DateTimeImmutable('2026-03-01'));

        self::assertSame(3_999, $product->price->minorUnits);
        self::assertEquals(new DateTimeImmutable('2026-03-01'), $product->pricedSince());
        self::assertEquals(ReferencePrice::of($this->cad(4_999), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-01')), $product->referencePrice());
    }

    public function testAProductWithoutAStartRecordsNoReference(): void
    {
        $product = $this->product();
        $product->reprice($this->cad(3_999), new DateTimeImmutable('2026-03-01'));

        self::assertNull($product->referencePrice());
        self::assertEquals(new DateTimeImmutable('2026-03-01'), $product->pricedSince());
    }

    public function testTheSamePriceDatedDatesOnlyAnUnknownStart(): void
    {
        $product = $this->product();
        $product->reprice($this->cad(4_999), new DateTimeImmutable('2026-01-01'));
        $product->reprice($this->cad(4_999), new DateTimeImmutable('2026-02-01'));

        self::assertEquals(new DateTimeImmutable('2026-01-01'), $product->pricedSince());
        self::assertNull($product->referencePrice());
    }

    public function testAnUndatedRepriceForgetsTheStartAndKeepsTheReference(): void
    {
        $product = $this->product(new DateTimeImmutable('2026-01-01'));
        $product->reprice($this->cad(3_999), new DateTimeImmutable('2026-03-01'));
        $product->reprice($this->cad(2_999));

        self::assertNull($product->pricedSince());
        self::assertSame(4_999, $product->referencePrice()?->price->minorUnits);

        $product->reprice($this->cad(1_999), new DateTimeImmutable('2026-05-01'));

        self::assertSame(4_999, $product->referencePrice()?->price->minorUnits);
    }

    public function testAPriceChargedForNoTimeOrForNothingIsNoReference(): void
    {
        $product = $this->product(new DateTimeImmutable('2026-01-01'));
        $product->reprice($this->cad(3_999), new DateTimeImmutable('2026-01-01'));

        self::assertNull($product->referencePrice());

        $free = Product::create('MAP', ProductKind::Digital, 'Carte', Money::zero(Currency::of('CAD')), 'goods', new DateTimeImmutable('2026-01-01'));
        $free->reprice($this->cad(500), new DateTimeImmutable('2026-03-01'));

        self::assertNull($free->referencePrice());
    }

    public function testARepriceBeforeTheCurrentPriceIsRefused(): void
    {
        $product = $this->product(new DateTimeImmutable('2026-03-01T00:00:00+00:00'));

        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIs('The product DICE-D20 is priced at its base price since 2026-03-01T00:00:00+00:00: a new price starts after.');

        $product->reprice($this->cad(3_999), new DateTimeImmutable('2026-02-01T00:00:00+00:00'));
    }

    public function testAReferenceFromTheShopsRecordsIsKeptAndForgotten(): void
    {
        $product = $this->product();
        $reference = ReferencePrice::of($this->cad(5_999), new DateTimeImmutable('2025-11-01'), new DateTimeImmutable('2026-01-01'));
        $product->recordReferencePrice($reference);

        self::assertEquals($reference, $product->referencePrice());

        $product->recordReferencePrice(null);

        self::assertNull($product->referencePrice());
    }

    /**
     * The three columns are written together; a row missing one of them, written by hand, holds no reference.
     *
     * @return iterable<string, array{?int, ?string, ?string}>
     */
    public static function partialRows(): iterable
    {
        yield 'no price' => [null, '2026-01-01', '2026-03-01'];
        yield 'no start' => [4_999, null, '2026-03-01'];
        yield 'no end' => [4_999, '2026-01-01', null];
    }

    #[DataProvider('partialRows')]
    public function testARowMissingPartOfItsReferenceHoldsNone(?int $price, ?string $from, ?string $until): void
    {
        $product = $this->product();
        $row = new ReflectionObject($product);
        $row->getProperty('referencePrice')->setValue($product, $price);
        $row->getProperty('referenceChargedFrom')->setValue($product, null === $from ? null : new DateTimeImmutable($from));
        $row->getProperty('referenceChargedUntil')->setValue($product, null === $until ? null : new DateTimeImmutable($until));

        self::assertNull($product->referencePrice());
    }

    public function testAReferenceInAnotherCurrencyIsRefused(): void
    {
        $this->expectException(CatalogRefused::class);

        $this->product()->recordReferencePrice(ReferencePrice::of(Money::of(5_999, Currency::of('USD')), new DateTimeImmutable('2025-11-01'), new DateTimeImmutable('2026-01-01')));
    }

    public function testTheBasePriceIsAReferenceUntilAReductionStarts(): void
    {
        $product = $this->product(new DateTimeImmutable('2026-01-01'));

        self::assertEquals(ReferencePrice::of($this->cad(4_999), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-11-27')), $product->basePriceUntil(new DateTimeImmutable('2026-11-27')));
        self::assertNull($product->basePriceUntil(new DateTimeImmutable('2026-01-01')));
        self::assertNull($this->product()->basePriceUntil(new DateTimeImmutable('2026-11-27')));

        $free = Product::create('MAP', ProductKind::Digital, 'Carte', Money::zero(Currency::of('CAD')), 'goods', new DateTimeImmutable('2026-01-01'));

        self::assertNull($free->basePriceUntil(new DateTimeImmutable('2026-11-27')));
    }

    private function product(?DateTimeImmutable $pricedSince = null): Product
    {
        return Product::create('DICE-D20', ProductKind::Physical, 'Dé à 20 faces', $this->cad(4_999), 'goods', $pricedSince);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}
