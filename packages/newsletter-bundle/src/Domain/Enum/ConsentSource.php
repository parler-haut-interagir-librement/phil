<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * Where a change of consent came from.
 */
enum ConsentSource: string
{
    /** A subscription form the person filled. */
    case Form = 'form';

    /** The page the signed link of a confirmation opens. */
    case Confirmation = 'confirmation';

    /** The preference center. */
    case Preferences = 'preferences';

    /** An unsubscription: the link of a message, the button of a mail client or a message to the unsubscribe mailbox. */
    case Unsubscribe = 'unsubscribe';

    /** An automation of the application. */
    case Automation = 'automation';

    /** The application, for a request made another way: an import, a call, a desk. */
    case Application = 'application';

    /** The erasure of the person's data. */
    case Erasure = 'erasure';

    /** The end of a request that nobody confirmed in time. */
    case Expiry = 'expiry';

    /** The page the message to an inactive subscriber opens, where they say they want to stay. */
    case Renewal = 'renewal';

    /** The silence of an inactive subscriber who was asked whether they want to stay. */
    case Inactivity = 'inactivity';
}
