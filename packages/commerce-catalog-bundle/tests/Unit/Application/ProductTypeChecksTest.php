<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Application;

use ArrayObject;
use Override;
use Phil\CommerceCatalogBundle\Application\Contract\ProductTypes;
use Phil\CommerceCatalogBundle\Application\ProductTypeChecks;
use Phil\CommerceCatalogBundle\Application\ProductVariants;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductTypeChecks::class)]
final class ProductTypeChecksTest extends TestCase
{
    /** @var ArrayObject<int, array{string, array<string, string>}> */
    private ArrayObject $asked;

    private InMemoryProducts $products;

    private ProductTypeChecks $checks;

    #[Override]
    protected function setUp(): void
    {
        $this->products = new InMemoryProducts();
        $this->asked = new ArrayObject();
        $types = new readonly class($this->asked) implements ProductTypes {
            /**
             * @param ArrayObject<int, array{string, array<string, string>}> $asked
             */
            public function __construct(private ArrayObject $asked)
            {
            }

            #[Override]
            public function problemsOf(string $type, array $attributes): array
            {
                $this->asked[] = [$type, $attributes];

                return isset($attributes['gtin']) ? [] : ['gtin' => 'required'];
            }
        };
        $this->checks = new ProductTypeChecks($this->products, new ProductVariants($this->products, $this->products), $types);
    }

    public function testAProductWithoutATypeHasNoProblem(): void
    {
        $dice = $this->product('DICE');

        self::assertNull($this->checks->typeOf($dice));
        self::assertSame([], $this->checks->problemsOf($dice));
        self::assertSame([], $this->asked->getArrayCopy());
    }

    public function testAProductIsCheckedAgainstItsType(): void
    {
        $dice = $this->product('DICE');
        $dice->assignType('dice');
        $dice->describe('faces', '20');

        self::assertSame('dice', $this->checks->typeOf($dice));
        self::assertSame(['gtin' => 'required'], $this->checks->problemsOf($dice));
        self::assertSame([['dice', ['faces' => '20']]], $this->asked->getArrayCopy());
    }

    public function testAVariantIsCheckedAgainstItsFamilysTypeWithWhatItInherits(): void
    {
        $tee = $this->product('TEE');
        $tee->defineAxes(['colour', 'size'], ['colour']);
        $tee->assignType('shirt');
        $tee->describe('cut', 'boxy');

        $variants = new ProductVariants($this->products, $this->products);
        $black = $variants->createSubFamily($tee, 'TEE-BLACK', ['colour' => 'black']);
        $black->describe('mockup', 'black.png');

        $medium = $variants->create($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M']);
        $medium->describe('gtin', '0012345678905');

        self::assertSame('shirt', $this->checks->typeOf($black));
        self::assertSame('shirt', $this->checks->typeOf($medium));
        self::assertSame([], $this->checks->problemsOf($medium));
        self::assertSame([['shirt', ['cut' => 'boxy', 'gtin' => '0012345678905', 'mockup' => 'black.png']]], $this->asked->getArrayCopy());
    }

    public function testAVariantWhoseFamilyIsGoneHasNoType(): void
    {
        $tee = Product::create('TEE', ProductKind::Physical, 'TEE', Money::of(1_000, Currency::of('CAD')), 'goods');
        $tee->defineAxes(['size']);
        $tee->assignType('shirt');

        $orphan = Product::variant($tee, 'TEE-M', ['size' => 'M']);

        self::assertNull($this->checks->typeOf($orphan));
        self::assertSame([], $this->checks->problemsOf($orphan));
    }

    private function product(string $sku): Product
    {
        $product = Product::create($sku, ProductKind::Physical, $sku, Money::of(1_000, Currency::of('CAD')), 'goods');
        $this->products->add($product);

        return $product;
    }
}
