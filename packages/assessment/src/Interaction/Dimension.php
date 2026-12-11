<?php

declare(strict_types=1);

namespace Phil\Assessment\Interaction;

/**
 * What a unit measures: a numeric answer converts only between units of the same dimension.
 */
enum Dimension: string
{
    case Length = 'length';
    case Mass = 'mass';
    case Time = 'time';
    case Volume = 'volume';
}
