<?php

declare(strict_types=1);

namespace Phil\UxCss\Contrast;

/**
 * The state a control is in when the two colours of a pair are seen, as the stylesheet paints it. The focus has none:
 * it changes no fill, its ring is a pair of its own.
 */
enum State: string
{
    case Rest = 'rest';

    /**
     * The background moved towards the text colour of the page by `--phil-mix-hover`.
     */
    case Hover = 'hover';

    /**
     * The background moved towards the text colour of the page by `--phil-mix-active`.
     */
    case Active = 'active';

    /**
     * Both colours at `--phil-opacity-disabled` over the surface.
     */
    case Disabled = 'disabled';
}
