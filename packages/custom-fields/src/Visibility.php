<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * Who sees a field's value.
 */
enum Visibility: string
{
    /** Everyone who sees the record. */
    case Public = 'public';

    /** The staff audience only: never in a public page, feed or export. */
    case Internal = 'internal';

    /** Whoever holds the field's `permission`, whatever the audience. */
    case Restricted = 'restricted';

    /**
     * Nobody reads it back: the staff writes it, the application reads it through `Record::secret()`, and it is kept
     * apart from the other values so that it goes to an encrypted store.
     */
    case Secret = 'secret';
}
