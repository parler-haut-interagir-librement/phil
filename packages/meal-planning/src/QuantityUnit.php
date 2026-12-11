<?php

declare(strict_types=1);

namespace Phil\MealPlanning;

/**
 * The unit of an ingredient's quantity: grams, millilitres or pieces, so that quantities stay whole numbers and add up
 * without conversion. A kilogram is 1000 grams, a dozen eggs 12 pieces.
 */
enum QuantityUnit: string
{
    case Gram = 'g';
    case Millilitre = 'ml';
    case Piece = 'piece';
}
