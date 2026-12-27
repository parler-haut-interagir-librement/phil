<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogCodeLookup;
use Phil\CommerceQuickOrderBundle\Infrastructure\Memory\InMemoryGtinIndex;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\ClosedDoor;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Products;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogCodeLookup::class)]
#[CoversClass(InMemoryGtinIndex::class)]
final class CatalogCodeLookupTest extends TestCase
{
    private Products $products;

    private ClosedDoor $door;

    private InMemoryGtinIndex $gtins;

    private CatalogCodeLookup $lookup;

    protected function setUp(): void
    {
        $this->products = new Products();
        $this->door = new ClosedDoor();

        foreach (['DICE-D20', 'dice-lower', '4006381333931', 'BOOK', 'BOOK-POCKET'] as $sku) {
            $this->products->add(Product::create($sku, ProductKind::Physical, $sku, Catalogue::price(), 'goods'));
        }

        $this->gtins = new InMemoryGtinIndex();
        $this->lookup = new CatalogCodeLookup($this->products, $this->door, $this->gtins);
    }

    public function testASkuAnswersAsTyped(): void
    {
        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('DICE-D20', Shop::cart()));
        self::assertEquals([SellableReference::of('product', 'dice-lower')], $this->lookup->candidatesFor('dice-lower', Shop::cart()));
    }

    public function testASkuTypedInLowercaseAnswersInCapitals(): void
    {
        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('dice-d20', Shop::cart()));
    }

    public function testASkuOfDigitsWinsOverTheGtinItSpells(): void
    {
        $this->gtins->index(Gtin::fromString('4006381333931'), 'BOOK');

        self::assertEquals([SellableReference::of('product', '4006381333931')], $this->lookup->candidatesFor('4006381333931', Shop::cart()));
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

        self::assertEquals([SellableReference::of('product', 'BOOK'), SellableReference::of('product', 'BOOK-POCKET')], $this->lookup->candidatesFor($code, Shop::cart()));
    }

    public function testAnEanWithHyphensFindsItsProduct(): void
    {
        $this->gtins->index(Gtin::fromString('4006381333931'), 'DICE-D20');

        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('4-006381-333931', Shop::cart()));
    }

    public function testAnUpcAFindsTheProductIndexedByItsEan(): void
    {
        $this->gtins->index(Gtin::fromString('0036000291452'), 'DICE-D20');

        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('036000 291452', Shop::cart()));
    }

    public function testACodeThatIsNeitherSkuNorBarcodeAnswersNothing(): void
    {
        self::assertSame([], $this->lookup->candidatesFor('NOPE', Shop::cart()));
        self::assertSame([], $this->lookup->candidatesFor('4006381333932', Shop::cart()));
        self::assertSame([], $this->lookup->candidatesFor('9780306406158', Shop::cart()));
    }

    public function testWithoutAnIndexABarcodeAnswersNothing(): void
    {
        self::assertSame([], new CatalogCodeLookup($this->products, $this->door)->candidatesFor('9780306406157', Shop::cart()));
    }

    public function testAnIndexedGtinWithoutProductAnswersNothing(): void
    {
        self::assertSame([], $this->gtins->skusOf(Gtin::fromString('9780306406157')));
    }

    public function testASkuReservedToOthersAnswersAsAnUnknownOne(): void
    {
        $this->door->reserve('DICE-D20');

        self::assertSame([], $this->lookup->candidatesFor('DICE-D20', Shop::cart()));
        self::assertSame([], $this->lookup->candidatesFor('dice-d20', Shop::cart()));

        $member = Shop::cart();
        $member->assignCustomer('member');
        self::assertEquals([SellableReference::of('product', 'DICE-D20')], $this->lookup->candidatesFor('DICE-D20', $member));
    }

    public function testABarcodeOfAReservedProductLeavesOnlyTheOthers(): void
    {
        $this->gtins->index(Gtin::fromString('9780306406157'), 'BOOK');
        $this->gtins->index(Gtin::fromString('9780306406157'), 'BOOK-POCKET');

        $this->door->reserve('BOOK');

        self::assertEquals([SellableReference::of('product', 'BOOK-POCKET')], $this->lookup->candidatesFor('9780306406157', Shop::cart()));

        $this->door->reserve('BOOK-POCKET');
        self::assertSame([], $this->lookup->candidatesFor('9780306406157', Shop::cart()));
    }

    public function testAReservedSkuNeverHidesWhatItsCodeWouldFindWithoutIt(): void
    {
        $this->products->add(Product::create('DICE-LOWER', ProductKind::Physical, 'In capitals', Catalogue::price(), 'goods'));
        $this->gtins->index(Gtin::fromString('4006381333931'), 'BOOK');
        $this->door->reserve('dice-lower');
        $this->door->reserve('4006381333931');

        self::assertEquals([SellableReference::of('product', 'DICE-LOWER')], $this->lookup->candidatesFor('dice-lower', Shop::cart()));
        self::assertEquals([SellableReference::of('product', 'BOOK')], $this->lookup->candidatesFor('4006381333931', Shop::cart()));
    }
}
