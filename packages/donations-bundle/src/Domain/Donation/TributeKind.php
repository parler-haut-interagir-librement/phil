<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

/**
 * Whom a gift made in someone's name is for.
 */
enum TributeKind: string
{
    /** In honour of a living person: a birthday, a wedding, a thank-you. */
    case Honour = 'honour';

    /** In memory of a person who died. */
    case Memory = 'memory';
}
