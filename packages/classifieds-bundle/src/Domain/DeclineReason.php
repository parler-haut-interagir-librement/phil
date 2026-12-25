<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain;

/**
 * Why a response was declined, for the member who sent it.
 */
enum DeclineReason: string
{
    /** The author declined it. */
    case Author = 'author';

    /** The ad was closed, or removed by a moderator, while the response waited. */
    case AdClosed = 'ad_closed';
}
