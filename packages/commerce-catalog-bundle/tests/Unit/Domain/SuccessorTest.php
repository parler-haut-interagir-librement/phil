<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Domain;

use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Successor;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Successor::class)]
#[CoversClass(Product::class)]
final class SuccessorTest extends TestCase
{
    public function testASuccessorIsAProductAPathOrNone(): void
    {
        $product = Successor::product('DICE-2');
        $path = Successor::path('/categories/dice?sort=new');
        $gone = Successor::gone();

        self::assertSame(['DICE-2', null, false, 'product:DICE-2'], [$product->product, $product->path, $product->isGone(), $product->toString()]);
        self::assertSame([null, '/categories/dice?sort=new', false, 'path:/categories/dice?sort=new'], [$path->product, $path->path, $path->isGone(), $path->toString()]);
        self::assertSame([null, null, true, 'gone'], [$gone->product, $gone->path, $gone->isGone(), $gone->toString()]);

        foreach ([$product, $path, $gone] as $successor) {
            self::assertEquals($successor, Successor::fromString($successor->toString()));
        }

        self::assertSame('/', Successor::path('/')->path);
        self::assertSame('/'.str_repeat('a', 254), Successor::path('/'.str_repeat('a', 254))->path);
        self::assertSame(str_repeat('A', 64), Successor::product(str_repeat('A', 64))->product);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'empty' => [''];
        yield 'another kind' => ['category:dice'];
        yield 'gone with more' => ['gone:'];
        yield 'an invalid product' => ['product:'];
        yield 'an invalid path' => ['path:dice'];
        yield 'the prefix inside' => [' product:DICE'];
    }

    #[DataProvider('unreadable')]
    public function testAnUnreadableSuccessorIsNone(string $successor): void
    {
        self::assertNull(Successor::fromString($successor));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'relative' => ['categories/dice'];
        yield 'another site' => ['//example.com/dice'];
        yield 'absolute URL' => ['https://example.com/dice'];
        yield 'space' => ['/categories/board games'];
        yield 'backslash' => ['/categories\\dice'];
        yield 'newline' => ["/dice\n"];
        yield 'too long' => ['/'.str_repeat('a', 255)];
    }

    #[DataProvider('invalidPaths')]
    public function testAPathOfAnotherSiteOrBadlyWrittenIsRefused(string $path): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a path of the site: one "/" first, then up to 254 visible ASCII characters without "\\".', $path));

        Successor::path($path);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSkus(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => ['DICE 2'];
        yield 'leading dash' => ['-DICE'];
        yield 'too long' => [str_repeat('A', 65)];
        yield 'newline' => ["DICE\n"];
    }

    #[DataProvider('invalidSkus')]
    public function testAnInvalidSkuIsRefused(string $sku): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a SKU: up to 64 letters, digits, ".", "_" or "-", starting with a letter or digit.', $sku));

        Successor::product($sku);
    }

    public function testAProductWithdrawnForGoodNamesItsSuccessorUntilRestored(): void
    {
        $product = $this->product();
        $product->withdraw();
        self::assertNull($product->successor());

        $product->withdraw(Successor::product('DICE-2'));
        self::assertFalse($product->isActive());
        self::assertEquals(Successor::product('DICE-2'), $product->successor());

        $product->withdraw(Successor::gone());
        self::assertEquals(Successor::gone(), $product->successor());

        $product->restore();
        self::assertTrue($product->isActive());
        self::assertNull($product->successor());

        $product->withdraw(Successor::path('/dice'));
        $product->withdraw();
        self::assertNull($product->successor());
    }

    public function testAProductNeverReplacesItself(): void
    {
        $product = $this->product();

        try {
            $product->withdraw(Successor::product('DICE'));
            self::fail('A product replacing itself is refused.');
        } catch (InvalidValue $invalidValue) {
            self::assertSame('The product DICE cannot replace itself.', $invalidValue->getMessage());
        }

        self::assertTrue($product->isActive());
        self::assertNull($product->successor());
    }

    private function product(): Product
    {
        return Product::create('DICE', ProductKind::Physical, 'Dice', Money::of(500, Currency::of('CAD')), 'goods');
    }
}
