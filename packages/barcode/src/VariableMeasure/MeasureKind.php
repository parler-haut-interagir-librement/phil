<?php

declare(strict_types=1);

namespace Phil\Barcode\VariableMeasure;

/**
 * What the value written in a store's own code stands for.
 */
enum MeasureKind: string
{
    /** The price to pay, in the currency's smallest unit at the layout's decimals. */
    case Price = 'price';
    /** The weight, in the unit at the layout's decimals: grams for a kilogram to three decimals. */
    case Weight = 'weight';
    /** A number of pieces. */
    case Count = 'count';
    /** An amount taken off the price, on a discount label stuck over the article's code. */
    case Discount = 'discount';
}
