<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

/**
 * Why a request is refused or an accreditation withdrawn, from a closed list the applicant is told: a free text would
 * end up holding what nobody should keep about them.
 */
enum Reason: string
{
    case NoProofOfPublication = 'no-proof';
    case OutsideScope = 'outside-scope';
    case CapacityReached = 'capacity';
    case AfterDeadline = 'late';
    case Duplicate = 'duplicate';
    case FalseInformation = 'false-information';
    case ConductBreach = 'conduct';
    case BadgeMisuse = 'badge-misuse';
}
