<?php

declare(strict_types=1);

namespace Phil\Checkin\Contract;

use Phil\Checkin\CheckIn;

/**
 * The admissions a ledger recorded, read back for a report — who came, and when. A ledger that keeps its check-ins
 * implements it beside `CheckInLedger`.
 */
interface AdmissionHistory
{
    /**
     * The admissions of the credentials asked, in the order they were scanned, then of their scan identifiers; refusals
     * and check-outs left out.
     *
     * @param list<string> $credentialIds
     *
     * @return list<CheckIn>
     */
    public function admissionsOf(array $credentialIds): array;
}
