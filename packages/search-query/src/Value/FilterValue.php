<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

/**
 * A value of a filter, read according to the kind of its field.
 */
interface FilterValue
{
    /**
     * The value as it is typed after the colon.
     */
    public function write(): string;
}
