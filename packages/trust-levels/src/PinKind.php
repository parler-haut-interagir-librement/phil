<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

/**
 * How a level set by hand holds: a grant is a floor the activity never takes the member below, a restriction a ceiling
 * the activity never lifts the member above.
 */
enum PinKind: string
{
    case Granted = 'granted';
    case Restricted = 'restricted';
}
