<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * When the children of a competency make it proficient: all of them, at least a number of them, or never — the
 * competency is then rated only directly.
 */
enum AggregationKind: string
{
    case All = 'all';
    case AtLeast = 'at-least';
    case Manual = 'manual';
}
