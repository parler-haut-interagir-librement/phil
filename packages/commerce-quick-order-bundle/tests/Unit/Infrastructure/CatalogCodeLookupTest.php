<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryGtinIndex;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogCodeLookup::class)]
#[CoversClass(InMemoryGtinIndex::class)]
final class CatalogCodeLookupTest extends TestCase
{
    private ProductRepository $products;

    private InMemoryGtinIndex $gtins;

    private CatalogCodeLookup $lookup;

    protected function setUp(): void
    {
        $this->products = new class implements ProductRepository {
            /** @var array<string, Product> */
            private array $products = [];

            #[Override]
            public function find(string $sku): ?Product
            {
                return $this->products[$sku] ?? null;
            }

            #[Override]
            public function add(Product $product): void
            {
                $this->products[$product->sku] = $product;
            }
        };

        foreach (['DICE-D20', 'dice-lower', '4006381333931', 'BOOK', 'BOOK-POCKET'] as $sku) {
            $this->products->add(Product::create($sku, ProductKind::Physical, $sku, Catalogue::price(), 'goods'));
        }

        $this->gtins = new InMemoryGtinIndex();
        $this->lookup = new CatalogCodeLookup($this->products, $this->gtins);
    }

    public function testASkuAnswersAsTyped(): void
    {
        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('DICE-D20'));
        self::assertEquals([SellableReference::of('product', 'dice-lower')], $this->lookup->candidatesFor('dice-lower'));
    }

    public function testASkuTypedInLowercaseAnswersInCapitals(): void
    {
        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('dice-d20'));
    }

    public function testASkuOfDigitsWinsOverTheGtinItSpells(): void
    {
        $this->gtins->index(Gtin::fromString('4006381333931'), 'BOOK');

        self::assertEquals([SellableReference::of('product', '4006381333931')], $this->lookup->candidatesFor('4006381333931'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function writingsOfTheSameBook(): iterable
    {
        yield 'the ISBN-13' => ['9780306406157'];
        yield 'the ISBN-13 with hyphens' => ['978-0-306-40615-7'];
        yield 'the ISBN-10' => ['0306406152'];
        yield 'the ISBN-10 with hyphens' => ['0-306-40615-2'];
        yield 'the GTIN-14' => ['09780306406157'];
    }

    #[DataProvider('writingsOfTheSameBook')]
    public function testAGtinOrAnIsbnFindsTheProductsPrintedWithIt(string $code): void
    {
        $this->gtins->index(Isbn::fromString('9780306406157')->toGtin(), 'BOOK');
        $this->gtins->index(Gtin::fromString('9780306406157'), 'BOOK-POCKET');
        $this->gtins->index(Gtin::fromString('9780306406157'), 'BOOK');

        self::assertEquals([SellableReference::of('product', 'BOOK'), SellableReference::of('product', 'BOOK-POCKET')], $this->lookup->candidatesFor($code));
    }

    public function testAnEanWithHyphensFindsItsProduct(): void
    {
        $this->gtins->index(Gtin::fromString('4006381333931'), 'DICE-D20');

        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('4-006381-333931'));
    }

    public function testAnUpcAFindsTheProductIndexedByItsEan(): void
    {
        $this->gtins->index(Gtin::fromString('0036000291452'), 'DICE-D20');

        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('036000 291452'));
    }

    public function testACodeThatIsNeitherSkuNorBarcodeAnswersNothing(): void
    {
        self::assertSame([], $this->lookup->candidatesFor('NOPE'));
        self::assertSame([], $this->lookup->candidatesFor('4006381333932'));
        self::assertSame([], $this->lookup->candidatesFor('9780306406158'));
    }

    public function testWithoutAnIndexABarcodeAnswersNothing(): void
    {
        self::assertSame([], new CatalogCodeLookup($this->products)->candidatesFor('9780306406157'));
    }

    public function testAnIndexedGtinWithoutProductAnswersNothing(): void
    {
        self::assertSame([], $this->gtins->skusOf(Gtin::fromString('9780306406157')));
    }
}
