<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

/**
 * A field an update changes: its column and its value before and after, as text — a date as `YYYY-MM-DD`, yes and no
 * as `1` and `0` —, null for an empty field.
 */
final readonly class FieldChange
{
    public function __construct(
        public string $column,
        public ?string $before,
        public ?string $after,
    ) {
    }
}
