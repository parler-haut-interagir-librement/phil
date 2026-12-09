<?php

declare(strict_types=1);

namespace Phil\PdfWatermark;

/**
 * The edge of the page, as a reader sees it once the page is turned by its `/Rotate`, along which the mark runs.
 */
enum Edge
{
    case Bottom;
    case Top;
}
