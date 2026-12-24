<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * Why consent is implied, where the person was shown no text: the cases of Canada's anti-spam law, s. 10(9).
 */
enum ImpliedConsent: string
{
    /** An existing business relationship: a purchase in the last two years, an inquiry in the last six months (s. 10(10)). */
    case BusinessRelationship = 'business_relationship';

    /** An existing non-business relationship: a donation, volunteer work or a membership in the last two years (s. 10(13)). */
    case NonBusinessRelationship = 'non_business_relationship';

    /** The person published the address conspicuously, without refusing messages, and these concern their role. */
    case PublishedAddress = 'published_address';

    /** The person gave the address to the sender, without refusing messages, and these concern their role. */
    case DisclosedAddress = 'disclosed_address';
}
