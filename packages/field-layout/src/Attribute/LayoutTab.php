<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Attribute;

use Attribute;

/**
 * Declares a tab of the layout of a class, in the order the attributes are written.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class LayoutTab
{
    public function __construct(public string $name, public string $label)
    {
    }
}
