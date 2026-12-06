<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Enum;

/**
 * How a consultation asks to choose among its ideas.
 */
enum ConsultationBallot: string
{
    /** One idea per ballot. */
    case Single = 'single';

    /** One idea or more per ballot. */
    case Multiple = 'multiple';

    /** The ideas in order of preference. */
    case Ranked = 'ranked';
}
