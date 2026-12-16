<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Authentication;

/**
 * What the trusted results say of the author's domain.
 */
enum Verdict: string
{
    /** DMARC passed for the author's domain, or DKIM or SPF passed for a domain aligned with it. */
    case Pass = 'pass';

    /** DMARC failed: the message claims an author its domain did not send. */
    case Fail = 'fail';

    /** Nothing trusted says either way. */
    case None = 'none';
}
