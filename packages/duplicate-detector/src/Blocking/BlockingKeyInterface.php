<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Blocking;

use Phil\DuplicateDetector\Record;

/**
 * The keys of a record for blocking: a scan compares only the records that share a key, never every record with every
 * other. A record without a key is compared with no one through this blocking key.
 *
 * A scan whose caller may not read the sensitive fields gives the record without them: `value()` returns null for each.
 */
interface BlockingKeyInterface
{
    /**
     * @return list<string>
     */
    public function keys(Record $record): array;
}
