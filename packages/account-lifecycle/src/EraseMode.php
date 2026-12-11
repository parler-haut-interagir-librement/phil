<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

/**
 * What the eraser is asked to do with an account at the end of its notice.
 *
 * Delete is the default. Anonymize only asks the eraser to keep the account's content without the person; whether the
 * result is anonymized in law depends on the documented process of the application, which the package does not hold.
 */
enum EraseMode: string
{
    case Delete = 'delete';
    case Anonymize = 'anonymize';
}
