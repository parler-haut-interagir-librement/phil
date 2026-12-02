<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * The orders of the questions of a section. Each falls back to the newest first, then to the identifier.
 */
enum QuestionSort: string
{
    /** The newest first. */
    case Newest = 'newest';

    /** The latest answer, or the publication when there is none, first. */
    case Active = 'active';

    /** Only the questions without an answer, the newest first. */
    case Unanswered = 'unanswered';

    /** The most votes first. */
    case Top = 'top';

    /** The stored Hot key of phil/ranking: votes on a logarithm, halved every half-life. */
    case Hot = 'hot';
}
