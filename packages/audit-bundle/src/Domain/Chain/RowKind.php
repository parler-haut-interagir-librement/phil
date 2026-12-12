<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Chain;

/**
 * What a row of the trail records.
 */
enum RowKind: string
{
    /** An audited event. */
    case Event = 'event';

    /** A restore of the database: the rows after the last anchor may be gone, and this row says so. */
    case Discontinuity = 'discontinuity';

    /** The removal of a segment's oldest rows, recorded in the service segment: what was removed, and its anchored ends. */
    case Purge = 'purge';
}
