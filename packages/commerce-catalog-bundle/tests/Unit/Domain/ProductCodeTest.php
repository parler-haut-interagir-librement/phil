<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductCodeKind;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\ProductCode;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

#[CoversClass(ProductCode::class)]
#[CoversClass(Product::class)]
final class ProductCodeTest extends TestCase
{
    public function testEachKindIsKeptInTheFormItIsShownIn(): void
    {
        $ean = ProductCode::ean(' 400-638-133-393-1 ');
        $ean8 = ProductCode::ean('96385074');
        $upc = ProductCode::upc("\t0 36000 29145 2\n");
        $upcE = ProductCode::upc('04252614');
        $isbn = ProductCode::isbn('ISBN 0-306-40615-2');

        self::assertSame([ProductCodeKind::Ean, '4006381333931', '04006381333931'], [$ean->kind, $ean->text, $ean->gtin->value]);
        self::assertSame([ProductCodeKind::Ean, '96385074', '00000096385074'], [$ean8->kind, $ean8->text, $ean8->gtin->value]);
        self::assertSame([ProductCodeKind::Upc, '036000291452', '00036000291452'], [$upc->kind, $upc->text, $upc->gtin->value]);
        self::assertSame([ProductCodeKind::Upc, '042100005264'], [$upcE->kind, $upcE->text]);
        self::assertSame([ProductCodeKind::Isbn, '9780306406157', '09780306406157'], [$isbn->kind, $isbn->text, $isbn->gtin->value]);
    }

    public function testAnEanAndTheUpcOfTheSameArticleAreOneGtin(): void
    {
        self::assertTrue(ProductCode::ean('0036000291452')->gtin->equals(ProductCode::upc('036000291452')->gtin));
    }

    public function testOfReadsEachKind(): void
    {
        foreach ([[ProductCodeKind::Ean, '4006381333931'], [ProductCodeKind::Upc, '036000291452'], [ProductCodeKind::Isbn, '9780306406157']] as [$kind, $text]) {
            self::assertEquals(ProductCode::of($kind, $text), match ($kind) {
                ProductCodeKind::Ean => ProductCode::ean($text),
                ProductCodeKind::Upc => ProductCode::upc($text),
                ProductCodeKind::Isbn => ProductCode::isbn($text),
            });
            self::assertSame($kind, ProductCode::of($kind, $text)->kind);
        }
    }

    /**
     * @return iterable<string, array{ProductCodeKind, string, string}>
     */
    public static function badCodes(): iterable
    {
        yield 'EAN of twelve digits' => [ProductCodeKind::Ean, '036000291452', '"036000291452" is no EAN: 13 or 8 digits.'];
        yield 'EAN of fourteen digits' => [ProductCodeKind::Ean, '04006381333931', 'is no EAN'];
        yield 'EAN with a wrong check digit' => [ProductCodeKind::Ean, '4006381333932', '"4006381333932" is not a valid code: '];
        yield 'UPC of thirteen digits' => [ProductCodeKind::Upc, '4006381333931', '"4006381333931" is not a valid code: '];
        yield 'UPC with a wrong check digit' => [ProductCodeKind::Upc, '036000291453', 'is not a valid code'];
        yield 'ISBN with a wrong check character' => [ProductCodeKind::Isbn, '0-306-40615-3', '"0-306-40615-3" is not a valid code: '];
        yield 'no ISBN' => [ProductCodeKind::Isbn, 'none', 'is not a valid code'];
    }

    #[DataProvider('badCodes')]
    public function testABadCodeIsRefused(ProductCodeKind $kind, string $text, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        ProductCode::of($kind, $text);
    }

    public function testAProductIsIdentifiedByOneCodeOfEachKind(): void
    {
        $product = $this->product();
        self::assertSame([], $product->codes());

        $product->identifyBy(ProductCode::isbn('0-306-40615-2'), ProductCode::upc('036000291452'), ProductCode::ean('4006381333931'));

        self::assertSame(['4006381333931', '036000291452', '9780306406157'], array_map(static fn (ProductCode $code): string => $code->text, $product->codes()));
        self::assertSame('036000291452', $product->code(ProductCodeKind::Upc)?->text);

        $product->identifyBy(ProductCode::ean('96385074'));
        self::assertNull($product->code(ProductCodeKind::Upc));
        self::assertSame(['96385074'], array_map(static fn (ProductCode $code): string => $code->text, $product->codes()));

        $product->identifyBy();
        self::assertSame([], $product->codes());
        self::assertNull(new ReflectionProperty(Product::class, 'codes')->getValue($product));
    }

    public function testTwoCodesOfAKindAreRefused(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A product takes one EAN at most.');

        $this->product()->identifyBy(ProductCode::ean('4006381333931'), ProductCode::ean('96385074'));
    }

    public function testAStoredCodeNoLongerReadableIsLeftOut(): void
    {
        $product = $this->product();
        new ReflectionProperty(Product::class, 'codes')->setValue($product, ['ean' => '4006381333932', 'upc' => '036000291452']);

        self::assertNull($product->code(ProductCodeKind::Ean));
        self::assertSame(['036000291452'], array_map(static fn (ProductCode $code): string => $code->text, $product->codes()));
    }

    private function product(): Product
    {
        return Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(1_000, Currency::of('CAD')), 'goods');
    }
}
