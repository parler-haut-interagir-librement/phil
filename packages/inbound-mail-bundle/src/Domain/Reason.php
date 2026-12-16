<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * Why a message was held, rejected or ignored.
 */
enum Reason: string
{
    /** No trusted result says the author's domain sent it. */
    case Unauthenticated = 'unauthenticated';

    /** DMARC failed for the author's domain. */
    case AuthenticationFailed = 'authentication_failed';

    /** The sender directory does not know the author. */
    case UnknownSender = 'unknown_sender';

    /** The recipient carries a reply token whose signature is wrong. */
    case ForgedReplyAddress = 'forged_reply_address';

    /** A limit of the reader cut the message: its octets or its parts. */
    case Truncated = 'truncated';

    /**
     * Its parts nest deeper than the reader reads: forwards of forwards, or a message built to tire a reader. Told
     * apart from `Truncated`, so that the moderation knows which limit to look at.
     */
    case TooDeeplyNested = 'too_deeply_nested';

    /** An attachment holds a known threat. */
    case InfectedAttachment = 'infected_attachment';

    /** An attachment could not be scanned, and the scan policy refuses it. */
    case UnscannedAttachment = 'unscanned_attachment';

    /** An attachment could not be scanned, and the scan policy keeps it flagged. */
    case FlaggedAttachment = 'flagged_attachment';

    /** A program sent it: answering could start a loop. */
    case AutoSubmitted = 'auto_submitted';

    /** Its raw message was incinerated before it was processed. */
    case Incinerated = 'incinerated';
}
