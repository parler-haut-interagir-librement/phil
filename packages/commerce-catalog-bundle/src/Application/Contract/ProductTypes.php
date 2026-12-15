<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Contract;

use Phil\CommerceCatalogBundle\Domain\Exception\CatalogRefused;

/**
 * The types of products — a book, a T-shirt, a set of dice —, each naming the attributes its products have, typed and
 * checked. `Infrastructure\CustomFields\CustomFieldsProductTypes` implements it on `phil/custom-fields-bundle`.
 */
interface ProductTypes
{
    /**
     * What a type refuses in a product's attributes: a missing required attribute, a value of the wrong form, a value
     * outside its choices. Attributes the type does not name are left to the product.
     *
     * @param array<string, string> $attributes attribute → value
     *
     * @return array<string, string> attribute → the reason it is refused, as `required`, `invalid` or `not_a_choice`,
     *                               by attribute; none when the type accepts them all
     *
     * @throws CatalogRefused when no type has this name
     */
    public function problemsOf(string $type, array $attributes): array;
}
