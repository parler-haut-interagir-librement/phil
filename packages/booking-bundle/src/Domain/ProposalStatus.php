<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain;

/**
 * Where a proposal of times stands; past its expiry, an open one is answered no more.
 */
enum ProposalStatus: string
{
    case Open = 'open';

    case Accepted = 'accepted';

    case Withdrawn = 'withdrawn';
}
