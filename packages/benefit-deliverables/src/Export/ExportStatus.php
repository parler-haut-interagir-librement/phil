<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Export;

/**
 * Where an export stands in the journal. The values are those a journal stores.
 */
enum ExportStatus: string
{
    /** Recorded before its file is written; one left so is an export whose process stopped halfway. */
    case Reserved = 'reserved';

    case Written = 'written';

    /** Stopped while its file was written, a benefit that ships nothing or too many rows for instance: no file left. */
    case Refused = 'refused';
}
