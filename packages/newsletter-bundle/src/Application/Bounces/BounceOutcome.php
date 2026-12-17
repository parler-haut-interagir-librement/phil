<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application\Bounces;

/**
 * What a bounce did to a subscriber.
 */
enum BounceOutcome: string
{
    /** The address no longer receives mail: suppressed. */
    case Bounced = 'bounced';

    /** A soft bounce, counted. */
    case Counted = 'counted';

    /** A spam report: suppressed. */
    case Complained = 'complained';

    /** A request to leave, by mail or from the provider. */
    case Unsubscribed = 'unsubscribed';

    /** Nothing to do: an automatic reply, a message the parser does not recognise, a provider's event about no subscriber. */
    case Ignored = 'ignored';

    /** Nothing changed: a recognised report of the mailbox that names no delivery under a signed tag, or that the parser could not decide, left for an operator. */
    case Review = 'review';
}
