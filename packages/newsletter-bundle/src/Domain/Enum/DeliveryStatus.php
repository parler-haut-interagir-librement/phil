<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * What became of one message to one subscriber.
 */
enum DeliveryStatus: string
{
    case Queued = 'queued';

    /** Claimed by the worker sending it: no other worker sends it meanwhile. */
    case Sending = 'sending';
    case Sent = 'sent';

    /** Not sent: the subscriber left, paused or is suppressed. */
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Bounced = 'bounced';

    /** Its worker stopped while sending it: nobody knows whether it left, and it is not sent again by itself. */
    case Interrupted = 'interrupted';
}
