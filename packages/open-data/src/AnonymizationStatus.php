<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * Where the anonymization behind an aggregate stands on a day, as the register of anonymizations (section 9 of the
 * Québec regulation, chapter A-2.1, r. 0.1) gives it.
 */
enum AnonymizationStatus: string
{
    /** Analysed (section 7) and not yet due for its reassessment. */
    case Anonymised = 'anonymised';

    /** Its periodic reassessment (section 8) is due or overdue. */
    case ReassessmentDue = 'reassessment-due';

    /** Never analysed, or its last reassessment failed: the information is not considered anonymized (section 8). */
    case NotAnonymised = 'not-anonymised';

    /** No line of the register under that identifier. */
    case Unknown = 'unknown';
}
