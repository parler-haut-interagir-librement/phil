<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

/**
 * A step Rotator::advance() took, or the reason it stopped.
 */
enum Step: string
{
    case Initialized = 'initialized';
    case Created = 'created';
    case Staged = 'staged';
    case Promoted = 'promoted';
    case Retired = 'retired';

    /** A pending key waits to be placed, or a staged key for its propagation delay. */
    case Waiting = 'waiting';

    /** A tester refused the staged key. */
    case Refused = 'refused';
}
