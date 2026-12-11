<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

/**
 * The shape of an end of an edge.
 */
enum EdgeEnd: string
{
    case None = 'none';
    case Arrow = 'arrow';
}
