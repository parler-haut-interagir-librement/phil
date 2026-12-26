<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

/**
 * Why submitted hotspots cannot be kept.
 */
enum HotspotProblem: string
{
    /** The SKU is missing, too long, or holds a control character. */
    case Sku = 'sku';

    /** The distance from the left is not a number from 0 to 100, with at most two decimals. */
    case Left = 'left';

    /** The distance from the top is not a number from 0 to 100, with at most two decimals. */
    case Top = 'top';

    /** More hotspots than an image may have. */
    case TooMany = 'too_many';

    /** The fields of the editor are missing or are not those it writes: nothing says what the user wanted. */
    case Malformed = 'malformed';
}
