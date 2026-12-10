<?php

declare(strict_types=1);

namespace Phil\LiveChat;

/**
 * Where a chat stands: waiting for an agent, left while nobody answers, answered by an agent, or closed.
 */
enum ChatStatus: string
{
    /** Opened while an agent may answer; in the queue. */
    case Waiting = 'waiting';

    /** Opened while nobody answers; handed off, and in the queue until an agent takes it. */
    case Offline = 'offline';

    /** Taken by an agent. */
    case Active = 'active';

    /** Closed by the visitor, by its agent or for want of activity. */
    case Closed = 'closed';

    /**
     * Whether the chat waits in the queue.
     */
    public function isQueued(): bool
    {
        return self::Waiting === $this || self::Offline === $this;
    }
}
