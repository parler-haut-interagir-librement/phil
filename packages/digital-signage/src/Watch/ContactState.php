<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Watch;

/**
 * Whether a screen still asks for its page. The values are fit for a translation key.
 */
enum ContactState: string
{
    case Responding = 'responding';

    /** It asked before, and not for longer than the watch allows. */
    case Silent = 'silent';

    /** It never asked: not installed yet, or never turned on. */
    case Never = 'never';
}
