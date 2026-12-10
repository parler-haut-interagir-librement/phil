<?php

declare(strict_types=1);

namespace Phil\LiveChat;

/**
 * Who wrote a line of a transcript: the visitor, the staff — never named, whichever agent it was —, or nobody any more,
 * when the author was erased.
 */
enum Speaker: string
{
    case Visitor = 'visitor';

    case Staff = 'staff';

    case Erased = 'erased';
}
