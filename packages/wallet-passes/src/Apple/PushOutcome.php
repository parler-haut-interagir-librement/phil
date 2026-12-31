<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

/**
 * What became of a notification sent to Apple.
 */
enum PushOutcome
{
    /** Apple took it; it may still be lost on the way to the phone. */
    case Accepted;

    /** The device no longer has the pass, or the token was never one: forget it. */
    case Gone;

    /** Apple is busy or did not answer: send it again later. */
    case Retry;

    /** Apple refuses the request, for a wrong setting most of the time: the device is kept. */
    case Refused;
}
