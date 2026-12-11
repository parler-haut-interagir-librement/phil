<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

/**
 * The six preset colors of JSON Canvas 1.0. The specification leaves their exact shade to the application, so that
 * they follow its theme.
 */
enum PresetColor: string
{
    case Red = '1';
    case Orange = '2';
    case Yellow = '3';
    case Green = '4';
    case Cyan = '5';
    case Purple = '6';
}
