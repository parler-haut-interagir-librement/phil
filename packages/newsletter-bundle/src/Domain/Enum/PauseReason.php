<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * Why a send run was paused.
 */
enum PauseReason: string
{
    /** The share of attempts the mail transport refused crossed its threshold. */
    case TransportFailures = 'transport_failures';

    /** The share of messages that bounced crossed its threshold. */
    case Bounces = 'bounces';

    /** The share of messages reported as spam crossed its threshold, in the run or, before it sent, in the recent runs of its profile. */
    case Complaints = 'complaints';

    /** Before the run sent: the SPF, DKIM or DMARC of its sender profile fails. */
    case Authentication = 'authentication';

    /** Before the run sent: its sender profile does not say who sends. */
    case Identification = 'identification';

    /** An operator paused it. */
    case Operator = 'operator';
}
