<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

/**
 * Why the author closed their ad. The ad is marked rather than deleted: who comes back to its page learns that it is
 * gone.
 */
enum Outcome: string
{
    case Sold = 'sold';

    case Given = 'given';

    case Swapped = 'swapped';

    /** The author keeps it, or found no taker. The page of the ad is taken down at once. */
    case Withdrawn = 'withdrawn';
}
