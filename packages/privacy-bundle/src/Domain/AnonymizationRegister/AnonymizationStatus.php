<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Domain\AnonymizationRegister;

/**
 * Where a line of the register of anonymizations stands on a given day.
 */
enum AnonymizationStatus: string
{
    /**
     * No analysis of the re-identification risks is recorded (section 7 of the Québec *Regulation respecting the
     * anonymization of personal information*): the information is still personal, at best de-identified.
     */
    case NotAnonymised = 'not_anonymised';

    case Anonymised = 'anonymised';

    /**
     * The date set for the next reassessment of the risks has come (section 8): until it is done, the organisation
     * cannot show that the information is still anonymized.
     */
    case ReassessmentDue = 'reassessment_due';
}
