<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

/**
 * Why a member's level changed.
 */
enum ChangeReason: string
{
    /** The activity reached a higher level. */
    case Promoted = 'promoted';

    /** The activity no longer kept the level after its grace. */
    case Demoted = 'demoted';

    /** A level was granted by hand. */
    case Granted = 'granted';

    /** A ceiling was set by hand. */
    case Restricted = 'restricted';

    /** The pin was lifted and the activity decided again. */
    case Released = 'released';
}
