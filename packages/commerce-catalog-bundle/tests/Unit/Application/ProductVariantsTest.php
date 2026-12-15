<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Application;

use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\InheritedField;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductVariants::class)]
final class ProductVariantsTest extends TestCase
{
    private InMemoryProducts $products;

    private ProductVariants $variants;

    private Product $shirt;

    protected function setUp(): void
    {
        $this->shirt = Product::create('SHIRT', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        $this->shirt->defineAxes(['size', 'colour']);

        $this->products = new InMemoryProducts($this->shirt, Product::create('MUG', ProductKind::Physical, 'Mug', Money::of(1_200, Currency::of('CAD')), 'goods'));
        $this->variants = new ProductVariants($this->products, $this->products);
    }

    public function testVariantsAreCreatedAndStored(): void
    {
        $red = $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $blue = $this->variants->create($this->shirt, 'SHIRT-L-BLUE', ['colour' => 'blue', 'size' => 'L'], Money::of(2_700, Currency::of('CAD')), 'Blue T-shirt');

        self::assertSame($red, $this->products->find('SHIRT-M-RED'));
        self::assertSame('Blue T-shirt', $blue->name());
        self::assertSame(['SHIRT-L-BLUE', 'SHIRT-M-RED'], array_map(static fn (Product $variant): string => $variant->sku, $this->variants->variantsOf($this->shirt)));
    }

    public function testAVariantIsFoundByItsValuesInAnyOrder(): void
    {
        $red = $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-L-RED', ['size' => 'L', 'colour' => 'red']);

        self::assertSame($red, $this->variants->find($this->shirt, ['colour' => 'red', 'size' => 'M']));
        self::assertSame($red, $this->variants->find($this->shirt, ['size' => 'M', 'colour' => 'red']));
        self::assertNull($this->variants->find($this->shirt, ['size' => 'S', 'colour' => 'red']));
        self::assertNull($this->variants->find($this->shirt, ['size' => 'M']));

        $red->withdraw();
        self::assertNull($this->variants->find($this->shirt, ['size' => 'M', 'colour' => 'red']));
        self::assertSame($red, $this->variants->find($this->shirt, ['size' => 'M', 'colour' => 'red'], withdrawn: true));
    }

    public function testTheChoicesAreThoseOfTheVariantsStillSold(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-A', ['size' => 'M', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-B', ['size' => 'L', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-C', ['size' => 'M', 'colour' => 'blue']);
        $this->variants->create($this->shirt, 'SHIRT-D', ['size' => 'XL', 'colour' => 'green'])->withdraw();

        self::assertSame(['size' => ['M', 'L'], 'colour' => ['red', 'blue']], $this->variants->choices($this->shirt));
        self::assertSame([], $this->variants->choices($this->products->find('MUG') ?? $this->shirt));
    }

    public function testAWithdrawnVariantFirstDoesNotStopTheChoices(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-A', ['size' => 'XL', 'colour' => 'green'])->withdraw();
        $this->variants->create($this->shirt, 'SHIRT-B', ['size' => 'M', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-C', ['size' => 'L', 'colour' => 'blue']);

        self::assertSame(['size' => ['M', 'L'], 'colour' => ['red', 'blue']], $this->variants->choices($this->shirt));
    }

    public function testAVariantWithTheSameValuesIsRefused(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red'])->withdraw();

        $this->expectExceptionObject(CatalogRefused::sameOptions('SHIRT', ['size' => 'M', 'colour' => 'red']));

        try {
            $this->variants->create($this->shirt, 'SHIRT-M-RED-2', ['colour' => 'red', 'size' => 'M']);
        } finally {
            self::assertNull($this->products->find('SHIRT-M-RED-2'));
        }
    }

    public function testATakenSkuIsRefused(): void
    {
        $this->expectExceptionObject(CatalogRefused::taken('MUG'));

        $this->variants->create($this->shirt, 'MUG', ['size' => 'M', 'colour' => 'red']);
    }

    public function testAVariantShowsItsFamilysAttributesUnderItsOwn(): void
    {
        $this->shirt->describe('material', 'cotton');
        $this->shirt->describe('fit', 'regular');

        $red = $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $red->describe('fit', 'slim');
        $red->describe('care', 'cold wash');

        $mug = $this->products->find('MUG');
        self::assertNotNull($mug);
        $mug->describe('volume', '350 ml');

        self::assertSame(['care' => 'cold wash', 'fit' => 'slim', 'material' => 'cotton'], $this->variants->attributesOf($red));
        self::assertSame(['fit' => 'regular', 'material' => 'cotton'], $this->variants->attributesOf($this->shirt));
        self::assertSame(['volume' => '350 ml'], $this->variants->attributesOf($mug));
    }

    public function testAFamilyPassesItsDecisionsDownToItsVariants(): void
    {
        $red = $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red'], Money::of(2_700, Currency::of('CAD')), 'Red shirt');
        $blue = $this->variants->create($this->shirt, 'SHIRT-M-BLUE', ['size' => 'M', 'colour' => 'blue']);
        $this->shirt->classify('clothing');
        $this->shirt->sellThrough(['web']);
        $this->shirt->trackSerialNumbers();

        $blue->classify('clothing');
        $blue->sellThrough(['web']);
        $blue->trackSerialNumbers();

        self::assertSame([$red], $this->variants->cascade($this->shirt));
        self::assertSame(['clothing', ['web'], true, 'Red shirt', 2_700], [$red->taxCategory(), $red->channels(), $red->tracksSerialNumbers(), $red->name(), $red->price->minorUnits]);
        self::assertSame([], $this->variants->cascade($this->shirt));

        $this->shirt->sellThrough([]);
        self::assertSame([$blue, $red], $this->variants->cascade($this->shirt));
        self::assertSame([], $blue->channels());

        $this->shirt->trackSerialNumbers(false);
        self::assertSame([$blue, $red], $this->variants->cascade($this->shirt));
        self::assertFalse($red->tracksSerialNumbers());

        $this->shirt->classify('goods');
        self::assertSame([$blue, $red], $this->variants->cascade($this->shirt));
        self::assertSame('goods', $blue->taxCategory());
    }

    public function testAFamilyIsShownWithTheRangeOfItsVariantsStillSold(): void
    {
        self::assertNull($this->variants->priceRange($this->shirt));

        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red'], Money::of(2_700, Currency::of('CAD')));
        self::assertSame([2_700, 2_700], $this->range());

        $this->variants->create($this->shirt, 'SHIRT-S-RED', ['size' => 'S', 'colour' => 'red'], Money::of(2_200, Currency::of('CAD')));
        $this->variants->create($this->shirt, 'SHIRT-L-RED', ['size' => 'L', 'colour' => 'red'], Money::of(3_100, Currency::of('CAD')));
        $this->variants->create($this->shirt, 'SHIRT-XL-RED', ['size' => 'XL', 'colour' => 'red'], Money::of(2_500, Currency::of('CAD')));

        $first = $this->variants->create($this->shirt, 'SHIRT-A-RED', ['size' => 'A', 'colour' => 'red'], Money::of(100, Currency::of('CAD')));
        $first->withdraw();

        $gone = $this->variants->create($this->shirt, 'SHIRT-XS-RED', ['size' => 'XS', 'colour' => 'red'], Money::of(100, Currency::of('CAD')));
        $gone->withdraw();

        self::assertSame([2_200, 3_100], $this->range());
    }

    public function testOnlyTheMissingCombinationsAreProposed(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-L-BLUE', ['colour' => 'blue', 'size' => 'L']);
        $this->variants->create($this->shirt, 'SHIRT-S-RED', ['size' => 'S', 'colour' => 'red'])->withdraw();

        self::assertSame([
            ['size' => 'S', 'colour' => 'blue'],
            ['size' => 'M', 'colour' => 'blue'],
            ['size' => 'L', 'colour' => 'red'],
        ], $this->variants->missingCombinations($this->shirt, ['colour' => ['red', 'blue', 'red'], 'size' => ['S', 'M', 'L']]));
    }

    public function testAnAxisLeftOutTakesTheValuesOfTheVariantsStillSold(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->variants->create($this->shirt, 'SHIRT-L-BLUE', ['size' => 'L', 'colour' => 'blue']);
        $this->variants->create($this->shirt, 'SHIRT-XL-GREEN', ['size' => 'XL', 'colour' => 'green'])->withdraw();

        // The values of the variants still sold, in the order of their SKUs: L before M, blue before red.
        self::assertSame([
            ['size' => 'L', 'colour' => 'red'],
            ['size' => 'M', 'colour' => 'blue'],
        ], $this->variants->missingCombinations($this->shirt));
        self::assertSame([
            ['size' => 'L', 'colour' => 'black'],
            ['size' => 'M', 'colour' => 'black'],
        ], $this->variants->missingCombinations($this->shirt, ['colour' => ['black']]));
    }

    public function testAVariantIsMatchedByItsValuesWhateverTheOrderOfTheAxes(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->shirt->defineAxes(['colour', 'size']);

        self::assertSame([['colour' => 'red', 'size' => 'S']], $this->variants->missingCombinations($this->shirt, ['colour' => ['red'], 'size' => ['S', 'M']]));
    }

    public function testAVariantMadeBeforeAnAxisWasAddedHasNoneOfItsCombinations(): void
    {
        $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->shirt->defineAxes(['size', 'colour', 'fabric']);

        self::assertSame([['size' => 'M', 'colour' => 'red', 'fabric' => 'wool']], $this->variants->missingCombinations($this->shirt, ['fabric' => ['wool']]));
    }

    public function testNothingIsMissingWithoutAxesOrValues(): void
    {
        $mug = $this->products->find('MUG');
        self::assertInstanceOf(Product::class, $mug);

        self::assertSame([], $this->variants->missingCombinations($mug));
        self::assertSame([], $this->variants->missingCombinations($this->shirt));
        self::assertSame([], $this->variants->missingCombinations($this->shirt, ['size' => [], 'colour' => ['red']]));
    }

    public function testAsManyCombinationsAsTheLimitAreListed(): void
    {
        $values = array_map(strval(...), range(1, 100));
        $limit = $this->variants->missingCombinations($this->shirt, ['size' => $values, 'colour' => \array_slice($values, 0, 10)]);

        self::assertCount(ProductVariants::MAX_COMBINATIONS, $limit);
        self::assertSame(['size' => '1', 'colour' => '1'], $limit[0]);
        self::assertSame(['size' => '1', 'colour' => '2'], $limit[1]);
        self::assertSame(['size' => '100', 'colour' => '10'], $limit[999]);
    }

    /**
     * @return iterable<string, array{array<string, list<string>>, string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'unknown axis' => [['size' => ['M'], 'fabric' => ['wool'], 'cut' => ['slim']], 'The family SHIRT has the axes size, colour only; fabric, cut is not one.'];
        yield 'blank value' => [['size' => ['M', ' ']], 'A variant of SHIRT gives its axis size a value of 1 to 64 characters, not blank.'];
        yield 'long value' => [['colour' => [str_repeat('é', 65)]], 'A variant of SHIRT gives its axis colour a value of 1 to 64 characters, not blank.'];
        yield 'too many' => [['size' => array_map(strval(...), range(1, 1_001)), 'colour' => ['red']], 'The values given for SHIRT cross into 1001 combinations; 1000 at most are listed.'];
    }

    /**
     * @param array<string, list<string>> $values
     */
    #[DataProvider('refusedValues')]
    public function testValuesNoVariantCouldTakeAreRefused(array $values, string $message): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->variants->missingCombinations($this->shirt, $values);
    }

    public function testALongestValueIsAccepted(): void
    {
        self::assertSame([['size' => str_repeat('é', 64), 'colour' => 'red']], $this->variants->missingCombinations($this->shirt, ['size' => [str_repeat('é', 64)], 'colour' => ['red']]));
    }

    public function testAFamilyOnTwoLevelsHasSubFamiliesThenVariants(): void
    {
        $tee = $this->twoLevels();
        $black = $this->variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black'], Money::of(2_800, Currency::of('CAD')));
        $white = $this->variants->createSubFamily($tee, 'TEE-WHITE', ['colour' => 'white']);
        $medium = $this->variants->create($tee, 'TEE-BLACK-M', ['size' => 'M', 'colour' => 'black']);
        $this->variants->create($tee, 'TEE-WHITE-L', ['colour' => 'white', 'size' => 'L']);

        self::assertSame($black, $this->products->find('TEE-BLACK'));
        self::assertSame(['TEE-BLACK', 'TEE-WHITE'], $this->skus($this->variants->subFamiliesOf($tee)));
        self::assertSame(['TEE-BLACK-M', 'TEE-WHITE-L'], $this->skus($this->variants->variantsOf($tee)));
        self::assertSame($white, $this->variants->subFamily($tee, ['colour' => 'white']));
        self::assertNull($this->variants->subFamily($tee, ['colour' => 'red']));
        self::assertSame('TEE-BLACK', $medium->subFamilySku());
        self::assertSame(['T-shirt — black / M', 2_800], [$medium->name(), $medium->price->minorUnits]);
        self::assertSame(['colour' => ['black', 'white'], 'size' => ['M', 'L']], $this->variants->choices($tee));
        self::assertSame($medium, $this->variants->find($tee, ['size' => 'M', 'colour' => 'black']));
        self::assertNull($this->variants->find($tee, ['colour' => 'black']));
        self::assertSame([['colour' => 'black', 'size' => 'L'], ['colour' => 'white', 'size' => 'M']], $this->variants->missingCombinations($tee));
        self::assertSame([2_500, 2_800], $this->priceRangeOf($tee));
    }

    public function testASubFamilyIsFoundByItsValuesInAnyOrder(): void
    {
        $tee = Product::create('TEE', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        // The first axes out of alphabetical order: a sub-family keeps its values in the order of the axes.
        $tee->defineAxes(['sleeve', 'colour', 'size'], ['sleeve', 'colour']);

        $this->products->add($tee);
        $short = $this->variants->createSubFamily($tee, 'TEE-BLACK-SHORT', ['colour' => 'black', 'sleeve' => 'short']);
        self::assertSame(['sleeve' => 'short', 'colour' => 'black'], $short->options());
        $short->withdraw();

        self::assertSame($short, $this->variants->subFamily($tee, ['colour' => 'black', 'sleeve' => 'short']));
        self::assertSame($short, $this->variants->subFamily($tee, ['sleeve' => 'short', 'colour' => 'black']));
        self::assertNull($this->variants->subFamily($tee, ['colour' => 'black']));
        self::assertSame($short->sku, $this->variants->create($tee, 'TEE-BLACK-SHORT-M', ['size' => 'M', 'sleeve' => 'short', 'colour' => 'black'])->subFamilySku());
    }

    public function testAVariantWaitsForItsSubFamily(): void
    {
        $tee = $this->twoLevels();

        $this->expectException(CatalogRefused::class);
        $this->expectExceptionMessageIsOrContains('The family TEE has no sub-family for black yet: create it before its variants.');

        $this->variants->create($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M']);
    }

    public function testASubFamilyIsCreatedOnceUnderAFreeSku(): void
    {
        $tee = $this->twoLevels();
        $this->variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black'])->withdraw();

        try {
            $this->variants->createSubFamily($tee, 'MUG', ['colour' => 'white']);
            self::fail('A SKU names one product.');
        } catch (CatalogRefused $catalogRefused) {
            self::assertSame('The SKU MUG already names a product.', $catalogRefused->getMessage());
        }

        $this->expectException(CatalogRefused::class);
        $this->expectExceptionMessageIsOrContains('A variant of TEE already has the values black.');

        $this->variants->createSubFamily($tee, 'TEE-NOIR', ['colour' => 'black']);
    }

    public function testAVariantShowsTheAttributesOfEachLevel(): void
    {
        $tee = $this->twoLevels();
        $tee->describe('material', 'cotton');
        $tee->describe('fit', 'regular');

        $black = $this->variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black']);
        $black->describe('mockup', 'black.png');
        $black->describe('fit', 'boxy');

        $medium = $this->variants->create($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M']);
        $medium->describe('gtin', '0012345678905');
        $medium->describe('mockup', 'black-m.png');

        self::assertSame(['fit' => 'boxy', 'gtin' => '0012345678905', 'material' => 'cotton', 'mockup' => 'black-m.png'], $this->variants->attributesOf($medium));
        self::assertSame(['fit' => 'boxy', 'material' => 'cotton', 'mockup' => 'black.png'], $this->variants->attributesOf($black));
    }

    public function testThePropertiesAreTheFamilysAmongTheAttributes(): void
    {
        $tee = $this->twoLevels();
        $tee->defineProperties(['print', 'cut']);
        $tee->describe('print', 'screen');
        $tee->describe('care', 'cold wash');

        $black = $this->variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black']);
        $black->describe('cut', 'boxy');

        $medium = $this->variants->create($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M']);
        $medium->describe('print', 'embroidery');

        $mug = $this->products->find('MUG');
        self::assertNotNull($mug);
        $mug->describe('volume', '350 ml');
        $mug->describe('glaze', 'matte');
        $mug->defineProperties(['volume']);

        self::assertSame(['cut' => 'boxy', 'print' => 'embroidery'], $this->variants->propertiesOf($medium));
        self::assertSame(['print' => 'screen'], $this->variants->propertiesOf($tee));
        self::assertSame(['volume' => '350 ml'], $this->variants->propertiesOf($mug));

        $orphan = Product::variant($tee, 'ORPHAN', ['colour' => 'red', 'size' => 'S'], subFamily: Product::subFamily($tee, 'TEE-RED', ['colour' => 'red']));
        $this->products->add($orphan);
        $this->products->add(Product::create('TEE', ProductKind::Physical, 'Gone', Money::of(1, Currency::of('CAD')), 'goods'));
        self::assertSame([], $this->variants->propertiesOf($orphan));

        $alone = new InMemoryProducts($orphan);
        self::assertSame([], new ProductVariants($alone, $alone)->propertiesOf($orphan));
    }

    public function testACascadePassesEachLevelDownFieldByField(): void
    {
        $tee = $this->twoLevels();
        $black = $this->variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black']);
        $white = $this->variants->createSubFamily($tee, 'TEE-WHITE', ['colour' => 'white'], Money::of(2_200, Currency::of('CAD')));
        $blackMedium = $this->variants->create($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M']);
        $whiteMedium = $this->variants->create($tee, 'TEE-WHITE-M', ['colour' => 'white', 'size' => 'M']);
        $whiteLarge = $this->variants->create($tee, 'TEE-WHITE-L', ['colour' => 'white', 'size' => 'L'], Money::of(2_400, Currency::of('CAD')));
        self::assertSame([], $this->variants->cascade($tee));

        $tee->reprice(Money::of(3_000, Currency::of('CAD')));
        $tee->classify('clothing');
        self::assertSame([$black, $blackMedium, $white, $whiteLarge, $whiteMedium], $this->variants->cascade($tee));
        self::assertSame([3_000, 3_000, 2_200, 2_200, 2_400], array_map(static fn (Product $product): int => $product->price->minorUnits, [$black, $blackMedium, $white, $whiteMedium, $whiteLarge]));
        self::assertSame('clothing', $whiteLarge->taxCategory());

        $whiteMedium->keepOwn(InheritedField::TaxCategory);
        $whiteMedium->classify('children');

        $white->rename('Snow T-shirt');
        $white->keepOwn(InheritedField::Name);

        $tee->classify('goods');
        self::assertSame([$black, $blackMedium, $white, $whiteLarge, $whiteMedium], $this->variants->cascade($tee));
        self::assertSame([['Snow T-shirt / M', 'children'], ['Snow T-shirt / L', 'goods']], array_map(static fn (Product $variant): array => [$variant->name(), $variant->taxCategory()], [$whiteMedium, $whiteLarge]));
        self::assertSame([], $this->variants->cascade($tee));
    }

    public function testAVariantOfAFamilyOnOneLevelTakesFromItsFamily(): void
    {
        $red = $this->variants->create($this->shirt, 'SHIRT-M-RED', ['size' => 'M', 'colour' => 'red']);
        $this->shirt->rename('Shirt');

        self::assertSame([$red], $this->variants->cascade($this->shirt));
        self::assertSame('Shirt — M / red', $red->name());
    }

    private function twoLevels(): Product
    {
        $tee = Product::create('TEE', ProductKind::Physical, 'T-shirt', Money::of(2_500, Currency::of('CAD')), 'goods');
        $tee->defineAxes(['colour', 'size'], ['colour']);

        $this->products->add($tee);

        return $tee;
    }

    /**
     * @param list<Product> $products
     *
     * @return list<string>
     */
    private function skus(array $products): array
    {
        return array_map(static fn (Product $product): string => $product->sku, $products);
    }

    /**
     * @return array{int, int}|null
     */
    private function priceRangeOf(Product $family): ?array
    {
        $range = $this->variants->priceRange($family);

        return null === $range ? null : [$range[0]->minorUnits, $range[1]->minorUnits];
    }

    /**
     * @return array{int, int}|null
     */
    private function range(): ?array
    {
        $range = $this->variants->priceRange($this->shirt);

        return null === $range ? null : [$range[0]->minorUnits, $range[1]->minorUnits];
    }
}
