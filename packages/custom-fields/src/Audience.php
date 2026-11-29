<?php

declare(strict_types=1);

namespace Phil\CustomFields;

/**
 * Who a page, a feed or an export is for.
 */
enum Audience: string
{
    /** Members and visitors: public fields, and restricted ones whose permission they hold. */
    case Public = 'public';

    /** The people who run the site: internal fields too, and the secret ones to write but never to read. */
    case Staff = 'staff';
}
