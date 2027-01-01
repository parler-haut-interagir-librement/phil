<?php

declare(strict_types=1);

namespace Phil\ContactSync\Exception;

use RuntimeException;

/**
 * A card cannot be written nor deleted over a weak entity tag, `W/"…"`: `If-Match` compares strongly (RFC 9110,
 * 13.1.1), and writing without that condition would overwrite someone else's change.
 */
final class WeakEntityTag extends RuntimeException implements ContactSyncException
{
    public static function given(): self
    {
        return new self('A card is written or deleted over a strong entity tag: the server gave a weak one, which matches no version.');
    }
}
