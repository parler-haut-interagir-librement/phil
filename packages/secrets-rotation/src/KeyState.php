<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * Where a key stands in its ring.
 */
enum KeyState: string
{
    /** Created, waiting to be placed where it serves: it neither signs nor verifies. */
    case Pending = 'pending';

    /** Placed everywhere: it verifies, so that every instance accepts it before one signs with it. */
    case Staged = 'staged';

    /** The one key that signs; it verifies too. */
    case Current = 'current';

    /** Replaced: it verifies what it signed until it is retired, unless it was compromised. */
    case Previous = 'previous';
}
