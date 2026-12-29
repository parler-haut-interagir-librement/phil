<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Infrastructure\Format;

use Override;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;

/**
 * Transactions of Ledger and hledger, the payee line carrying the narration:
 *
 * ```ledger
 * 2026/12/01 Payout po_1
 *     ; entry: po_1
 *     Assets:Processor  114.98 CAD
 *     Income:Sales  -100.00 CAD
 * ```
 */
final readonly class LedgerJournalFormat implements JournalFormat
{
    #[Override]
    public function name(): string
    {
        return 'ledger';
    }

    #[Override]
    public function write(array $entries): string
    {
        $text = '';

        foreach ($entries as $entry) {
            // A ";" starts a comment in Ledger, which would cut the narration short.
            $text .= $entry->date->format('Y/m/d').' '.str_replace(';', ',', $entry->narration)."\n";
            $text .= '    ; entry: '.$entry->reference."\n";

            foreach ($entry->postings as $posting) {
                $text .= \sprintf('    %s  %s %s', $posting->account, $posting->amount->toDecimal(), $posting->amount->currency->code)."\n";
            }

            $text .= "\n";
        }

        return $text;
    }
}
