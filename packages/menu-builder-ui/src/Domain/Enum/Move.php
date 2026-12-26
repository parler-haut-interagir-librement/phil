<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\Enum;

/**
 * Where an entry goes, with everything under it.
 */
enum Move: string
{
    /** Before the entry above it, at the same level. */
    case Up = 'up';

    /** After the entry below it, at the same level. */
    case Down = 'down';

    /** Under the entry above it, as its last one. */
    case In = 'in';

    /** Out of the entry that holds it, just after it. */
    case Out = 'out';
}
