<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

/**
 * Why an application was declined, picked from a closed list so that an author never writes a judgement of the
 * candidate; only the candidate ever reads it.
 */
enum DeclineReason: string
{
    case Full = 'full';

    case Schedule = 'schedule';

    case NotAFit = 'not_a_fit';

    case Other = 'other';

    /** Set by the sweep when the author let the answer deadline pass; never chosen by an author. */
    case NoAnswer = 'no_answer';

    /**
     * The reasons an author may pick.
     *
     * @return list<self>
     */
    public static function choosable(): array
    {
        return [self::Full, self::Schedule, self::NotAFit, self::Other];
    }
}
