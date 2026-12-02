<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * Why a moderator closed a question; the value is stored and shown to the author.
 */
enum CloseReason: string
{
    /** Another question already asks it; the closed one points to it. */
    case Duplicate = 'duplicate';

    /** Outside what the section is about. */
    case OffTopic = 'off_topic';

    /** Too vague to answer until the author adds details. */
    case NeedsDetails = 'needs_details';

    /** Answers would be opinions rather than facts. */
    case OpinionBased = 'opinion_based';
}
