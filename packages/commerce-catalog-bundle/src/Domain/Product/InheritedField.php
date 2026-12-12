<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\Product;

/**
 * A field a variant or a sub-family takes from the product above it until it keeps its own: inheritance is broken, and
 * restored, field by field. Attributes are inherited one by one without it: a variant's own attribute wins over the
 * same attribute above it.
 */
enum InheritedField: string
{
    /** The name above, followed by the values of the variant's own level. */
    case Name = 'name';

    /** The base price above, with the moment it was set and the reference price a struck price compares it with. */
    case Price = 'price';

    case TaxCategory = 'tax_category';

    /** The channels that sell it. */
    case Channels = 'channels';

    case SerialNumbers = 'serial_numbers';

    /**
     * The fields given, with one more or one less, in the order of the cases, by their values.
     *
     * @param list<self> $fields
     *
     * @return list<string>
     */
    public static function listed(array $fields, self $field, bool $kept): array
    {
        $listed = array_filter(self::cases(), static fn (self $each): bool => $each === $field ? $kept : \in_array($each, $fields, true));

        return array_values(array_map(static fn (self $each): string => $each->value, $listed));
    }
}
