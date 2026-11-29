<?php

declare(strict_types=1);

namespace Phil\CustomFieldsBundle\Application;

use Phil\CustomFields\Field;

/**
 * One value a page shows: its field — label, type, section — and the value, never empty.
 */
final readonly class ShownValue
{
    /**
     * @param int|float|string|bool|non-empty-list<string> $value
     */
    public function __construct(
        public Field $field,
        public int|float|string|bool|array $value,
    ) {
    }
}
