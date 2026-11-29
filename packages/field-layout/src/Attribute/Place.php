<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Attribute;

use Attribute;
use Phil\FieldLayout\Width;

/**
 * Places the property's field in a tab of the class's layout. Repeated, it places the field twice, each time under a
 * handle of its own. The conditions are rules of the JsonLogic subset of phil/form-logic.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::IS_REPEATABLE)]
final readonly class Place
{
    /**
     * @param array<array-key, mixed>|null $visibleWhen
     * @param array<array-key, mixed>|null $editableWhen
     */
    public function __construct(
        public string $tab,
        public ?string $handle = null,
        public Width $width = Width::Full,
        public ?string $label = null,
        public ?string $instructions = null,
        public ?string $tip = null,
        public ?string $warning = null,
        public ?array $visibleWhen = null,
        public ?array $editableWhen = null,
        public bool $alwaysSave = false,
    ) {
    }
}
