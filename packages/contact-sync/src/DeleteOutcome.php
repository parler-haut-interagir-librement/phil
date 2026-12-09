<?php

declare(strict_types=1);

namespace Phil\ContactSync;

/**
 * What became of a card the application asked the server to delete.
 */
enum DeleteOutcome: string
{
    /** The server deleted the card. */
    case Deleted = 'deleted';

    /** The server no longer had the card. */
    case AlreadyGone = 'already-gone';

    /** The card changed on the server since the version the application knew: nothing was deleted. */
    case Conflict = 'conflict';
}
