<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * Where a ticket stands. The values are fit for a database column.
 */
enum TicketStatus: string
{
    /** In the line, not called yet. */
    case Waiting = 'waiting';

    /** Called: the visitor has until the end of the return window to come. */
    case Called = 'called';

    /** Served: the visitor came and had their turn. */
    case Served = 'served';

    /** Called, and the return window ended before the visitor came. */
    case Missed = 'missed';

    /** The visitor left the line, or the staff took the ticket out of it. */
    case Left = 'left';

    /**
     * Whether the ticket still holds a place: waiting or called.
     */
    public function isActive(): bool
    {
        return self::Waiting === $this || self::Called === $this;
    }
}
