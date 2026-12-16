<?php

declare(strict_types=1);

namespace Phil\AgeGate;

/**
 * What a gate decides of a visitor's age signal. Only Allowed opens the content.
 */
enum AgeDecision: string
{
    case Allowed = 'allowed';
    case Refused = 'refused';

    /** No signal yet: show the brackets. */
    case SignalNeeded = 'signal-needed';

    /** A bracket from elsewhere that straddles the minimum age: a stronger signal is needed. */
    case Undetermined = 'undetermined';

    public function allows(): bool
    {
        return self::Allowed === $this;
    }
}
