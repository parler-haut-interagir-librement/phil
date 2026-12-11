<?php

declare(strict_types=1);

namespace Phil\JsonCanvas;

/**
 * How the background image of a group is drawn.
 */
enum BackgroundStyle: string
{
    /** Fills the group, cropped if need be. */
    case Cover = 'cover';
    /** Keeps the image's aspect ratio. */
    case Ratio = 'ratio';
    /** Tiles the image. */
    case Repeat = 'repeat';
}
