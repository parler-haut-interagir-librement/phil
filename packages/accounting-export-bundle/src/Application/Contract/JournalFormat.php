<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Application\Contract;

use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;

/**
 * A way to write entries for an accounting program to import. The bundle brings `csv`, `beancount` and `ledger`; a
 * service implementing this interface adds another, under its own name.
 */
interface JournalFormat
{
    /**
     * The name the export is asked for: lowercase letters, digits and "-".
     */
    public function name(): string;

    /**
     * @param list<JournalEntry> $entries
     */
    public function write(array $entries): string;
}
