<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Infrastructure\Form;

/**
 * The shape of the identifiers of the rentals, as `Phil\Stockroom\Identifier` checks it: a form refuses the others
 * beside their field, and a route does not match them.
 */
final class IdentifierFormat
{
    public const string PATTERN = '/^'.self::REQUIREMENT.'$/D';

    public const string REQUIREMENT = '[A-Za-z0-9][A-Za-z0-9._:-]{0,127}';

    private function __construct()
    {
    }
}
