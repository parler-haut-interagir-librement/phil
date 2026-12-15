<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

/**
 * Why one account acts for another.
 */
enum DelegationKind: string
{
    /** An adult who manages a minor's account: it holds only while the application says the subject is a minor. */
    case Guardian = 'guardian';

    /** A person who acts for another account within the rights granted, such as a colleague at the front desk. */
    case Assistant = 'assistant';
}
