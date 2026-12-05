<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

/**
 * What a comparison says of two records. None of them merges anything: a duplicate is proposed to a person, who merges.
 */
enum Verdict: string
{
    /** The score reaches the threshold of duplicates: very probably the same thing. */
    case Duplicate = 'duplicate';

    /** The score is between both thresholds: a person should look. */
    case Review = 'review';

    /** The score is below the threshold of review. */
    case Distinct = 'distinct';
}
