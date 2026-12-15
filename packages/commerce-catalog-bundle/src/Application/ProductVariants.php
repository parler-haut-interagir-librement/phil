<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Phil\CommerceCatalogBundle\Application\Contract\ProductFamilies;
use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Money;

/**
 * The variants of a family: each one a product of its own, which gives each axis of its family one value, and no two
 * of a family with the same values. What a buyer chooses among is read from the variants still sold.
 *
 * A family on two levels has sub-families first — one per colour —, each created before its variants. Each variant or
 * sub-family inherits from the product above it, field by field, through `cascade()`.
 */
final readonly class ProductVariants
{
    /** The combinations missingCombinations() lists at most: a form offers them one by one. */
    public const int MAX_COMBINATIONS = 1_000;

    public function __construct(
        private ProductRepository $products,
        private ProductFamilies $families,
    ) {
    }

    /**
     * Creates and stores a variant of the family; in a family on two levels, below the sub-family of its first values,
     * which exists already.
     *
     * @param array<string, string> $options axis → value
     */
    public function create(Product $family, string $sku, array $options, ?Money $price = null, ?string $name = null): Product
    {
        if ($this->products->find($sku) instanceof Product) {
            throw CatalogRefused::taken($sku);
        }

        $subFamily = null;

        if ($family->hasTwoLevels()) {
            $firstLevel = array_intersect_key($options, array_flip($family->firstLevelAxes()));
            $subFamily = $this->subFamily($family, $firstLevel) ?? throw CatalogRefused::noSubFamily($family->sku, $firstLevel);
        }

        $variant = Product::variant($family, $sku, $options, $price, $name, $subFamily);

        if ($this->find($family, $variant->options(), withdrawn: true) instanceof Product) {
            throw CatalogRefused::sameOptions($family->sku, $variant->options());
        }

        $this->products->add($variant);

        return $variant;
    }

    /**
     * Creates and stores a sub-family of a family on two levels: the values of its first level, which its variants
     * share.
     *
     * @param array<string, string> $options first-level axis → value
     */
    public function createSubFamily(Product $family, string $sku, array $options, ?Money $price = null, ?string $name = null): Product
    {
        if ($this->products->find($sku) instanceof Product) {
            throw CatalogRefused::taken($sku);
        }

        $subFamily = Product::subFamily($family, $sku, $options, $price, $name);

        if ($this->subFamily($family, $subFamily->options()) instanceof Product) {
            throw CatalogRefused::sameOptions($family->sku, $subFamily->options());
        }

        $this->products->add($subFamily);

        return $subFamily;
    }

    /**
     * @return list<Product> the variants of the family, withdrawn ones included, by SKU
     */
    public function variantsOf(Product $family): array
    {
        return array_values(array_filter($this->families->variantsOf($family->sku), static fn (Product $product): bool => !$product->isSubFamily()));
    }

    /**
     * @return list<Product> the sub-families of a family on two levels, withdrawn ones included, by SKU
     */
    public function subFamiliesOf(Product $family): array
    {
        return array_values(array_filter($this->families->variantsOf($family->sku), static fn (Product $product): bool => $product->isSubFamily()));
    }

    /**
     * The sub-family of these first-level values, whatever order they come in, withdrawn or not.
     *
     * @param array<string, string> $options first-level axis → value
     */
    public function subFamily(Product $family, array $options): ?Product
    {
        ksort($options, \SORT_STRING);

        return array_find($this->subFamiliesOf($family), static function (Product $subFamily) use ($options): bool {
            $own = $subFamily->options();
            ksort($own, \SORT_STRING);

            return $own === $options;
        });
    }

    /**
     * The variant of the family with these values, whatever order they come in; a withdrawn one only when asked.
     *
     * @param array<string, string> $options axis → value
     */
    public function find(Product $family, array $options, bool $withdrawn = false): ?Product
    {
        ksort($options, \SORT_STRING);

        return array_find($this->variantsOf($family), static function (Product $variant) use ($options, $withdrawn): bool {
            $own = $variant->options();
            ksort($own, \SORT_STRING);

            return $own === $options && ($withdrawn || $variant->isActive());
        });
    }

    /**
     * The values a buyer chooses among, axis by axis in the family's order, each value once, in the order of the
     * variants' SKUs: those of the variants still sold.
     *
     * @return array<string, list<string>> axis → values
     */
    public function choices(Product $family): array
    {
        $choices = array_fill_keys($family->axes(), []);

        foreach ($this->variantsOf($family) as $variant) {
            if (!$variant->isActive()) {
                continue;
            }

            foreach ($variant->options() as $axis => $value) {
                if (isset($choices[$axis]) && !\in_array($value, $choices[$axis], true)) {
                    $choices[$axis][] = $value;
                }
            }
        }

        return $choices;
    }

    /**
     * The combinations of values no variant of the family has yet, withdrawn ones included: those create() would
     * accept, for a form that offers to create the missing variants only. Axes come in the family's order, the last
     * one changing first, and values in the order given.
     *
     * @param array<string, list<string>> $values axis → the values to cross; an axis left out takes the values of the
     *                                            variants still sold, as choices() gives them
     *
     * @return list<array<string, string>> axis → value
     *
     * @throws InvalidValue when an axis is not the family's, a value is blank or longer than 64 characters, or the
     *                      values cross into more than MAX_COMBINATIONS combinations
     */
    public function missingCombinations(Product $family, array $values = []): array
    {
        $axes = $family->axes();

        if ([] === $axes) {
            return [];
        }

        $unknown = array_diff(array_keys($values), $axes);

        if ([] !== $unknown) {
            throw InvalidValue::because(\sprintf('The family %s has the axes %s only; %s is not one.', $family->sku, implode(', ', $axes), implode(', ', $unknown)));
        }

        $choices = $this->choices($family);
        $crossed = [];
        $count = 1;

        foreach ($axes as $axis) {
            $crossed[$axis] = array_unique($values[$axis] ?? $choices[$axis]);

            foreach ($crossed[$axis] as $value) {
                if ('' === trim($value) || mb_strlen($value) > 64) {
                    throw InvalidValue::because(\sprintf('A variant of %s gives its axis %s a value of 1 to 64 characters, not blank.', $family->sku, $axis));
                }
            }

            $count *= \count($crossed[$axis]);
        }

        if ($count > self::MAX_COMBINATIONS) {
            throw InvalidValue::because(\sprintf('The values given for %s cross into %d combinations; %d at most are listed.', $family->sku, $count, self::MAX_COMBINATIONS));
        }

        $existing = array_map(fn (Product $variant): array => $this->valuesOf($axes, $variant->options()), $this->variantsOf($family));

        return array_values(array_filter(
            $this->cross($crossed),
            fn (array $combination): bool => !\in_array($this->valuesOf($axes, $combination), $existing, true),
        ));
    }

    /**
     * The attributes a product shows: a variant's are its family's, then its sub-family's, then its own, each over
     * those above it; another product's are its own.
     *
     * @return array<string, string> attribute → value, by attribute
     */
    public function attributesOf(Product $product): array
    {
        $family = null === $product->family() ? null : $this->products->find($product->family());
        $subFamily = null === $product->subFamilySku() ? null : $this->products->find($product->subFamilySku());
        $attributes = [...$family?->attributes() ?? [], ...$subFamily?->attributes() ?? [], ...$product->attributes()];
        ksort($attributes, \SORT_STRING);

        return $attributes;
    }

    /**
     * The properties a product shows, among its attributes: those its family — or itself, for a product of its own —
     * names its properties, for a buyer to filter by. Its axes are never among them.
     *
     * @return array<string, string> property → value, by property
     */
    public function propertiesOf(Product $product): array
    {
        $owner = null === $product->family() ? $product : $this->products->find($product->family());

        return array_intersect_key($this->attributesOf($product), array_flip($owner?->properties() ?? []));
    }

    /**
     * Passes the fields a family's sub-families and variants inherit down to each of them, the sub-families first:
     * the name, the price, the tax category, the channels, whether the units carry serial numbers — each unless the
     * product keeps its own. Attributes and options stay each one's own.
     *
     * @return list<Product> the sub-families and variants changed, by SKU
     */
    public function cascade(Product $family): array
    {
        $parents = [];
        $changed = [];

        foreach ($this->subFamiliesOf($family) as $subFamily) {
            $parents[$subFamily->sku] = $subFamily;

            if ($subFamily->takeFrom($family)) {
                $changed[$subFamily->sku] = $subFamily;
            }
        }

        foreach ($this->variantsOf($family) as $variant) {
            $parent = $parents[(string) $variant->parentSku()] ?? $family;

            if ($variant->takeFrom($parent)) {
                $changed[$variant->sku] = $variant;
            }
        }

        ksort($changed, \SORT_STRING);

        return array_values($changed);
    }

    /**
     * The lowest and the highest base price of the variants still sold, for a family shown with a range of prices;
     * `null` when none is sold.
     *
     * @return array{Money, Money}|null
     */
    public function priceRange(Product $family): ?array
    {
        $range = null;

        foreach ($this->variantsOf($family) as $variant) {
            if (!$variant->isActive()) {
                continue;
            }

            $price = $variant->price;
            $range = null === $range ? [$price, $price] : [$price->isLessThan($range[0]) ? $price : $range[0], $price->isGreaterThan($range[1]) ? $price : $range[1]];
        }

        return $range;
    }

    /**
     * @param array<string, array<string>> $values axis → values, in the family's order
     *
     * @return list<array<string, string>>
     */
    private function cross(array $values): array
    {
        $combinations = [[]];

        foreach ($values as $axis => $axisValues) {
            $next = [];

            foreach ($combinations as $combination) {
                foreach ($axisValues as $value) {
                    $next[] = [...$combination, $axis => $value];
                }
            }

            $combinations = $next;
        }

        return $combinations;
    }

    /**
     * The values of a combination in the family's axis order, whatever order they were stored in; null for an axis the
     * family named after the variant was made.
     *
     * @param list<string>          $axes
     * @param array<string, string> $options
     *
     * @return list<string|null>
     */
    private function valuesOf(array $axes, array $options): array
    {
        return array_map(static fn (string $axis): ?string => $options[$axis] ?? null, $axes);
    }
}
