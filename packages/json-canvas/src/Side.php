<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

/**
 * The side of a node an edge is attached to.
 */
enum Side: string
{
    case Top = 'top';
    case Right = 'right';
    case Bottom = 'bottom';
    case Left = 'left';
}
