<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Domain\Enum;

/**
 * Where a candidacy stands: standing for the seats, withdrawn by its candidate, disqualified by a manager with a
 * public reason, or eliminated by the primary.
 */
enum CandidacyState: string
{
    case Standing = 'standing';
    case Withdrawn = 'withdrawn';
    case Disqualified = 'disqualified';
    case Eliminated = 'eliminated';
}
