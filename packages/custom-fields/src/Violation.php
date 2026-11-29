<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * A value refused by the validator: the field, why, and the limit it crossed when there is one (`max` for `too_long`,
 * `scale` for `too_precise`), as text.
 */
final readonly class Violation
{
    public function __construct(
        public string $field,
        public ViolationCode $code,
        public ?string $limit = null,
    ) {
    }
}
