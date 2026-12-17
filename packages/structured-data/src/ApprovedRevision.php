<?php

declare(strict_types=1);

namespace Phil\StructuredData;

use Phil\StructuredData\Contract\Approvable;
use Phil\StructuredData\Contract\Revisioned;

/**
 * What the structured data of a record is drawn from: the revision readers see. A draft never reaches a search engine
 * before the page itself does, and a rollback to an older revision takes the JSON-LD back with the page.
 */
final class ApprovedRevision
{
    /**
     * The approved revision of a `Revisioned` record; an `Approvable` record itself once approved; any other record as
     * it is. `null` when nothing of the record is approved: it has no structured data.
     *
     * A revision that says it is not approved is refused even when the record hands it over as approved.
     */
    public static function of(object $record): ?object
    {
        $revision = $record instanceof Revisioned ? $record->approvedRevision() : $record;

        if ($revision instanceof Approvable && !$revision->isApproved()) {
            return null;
        }

        return $revision;
    }
}
