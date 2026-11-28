<?php

declare(strict_types=1);

namespace Phil\PeerReview\Grading;

/**
 * What a grade rests on, so that it can be explained.
 */
enum Basis: string
{
    /** A teacher's assessment. */
    case Teacher = 'teacher';

    /** The peers' assessments. */
    case Peers = 'peers';

    /** Too few assessments to grade: the grade is null. */
    case TooFew = 'too-few';
}
