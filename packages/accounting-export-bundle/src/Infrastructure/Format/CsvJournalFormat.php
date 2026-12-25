<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Infrastructure\Format;

use Override;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;

/**
 * One row per posting, under a header, the debit and the credit in columns of their own, as a spreadsheet or the import
 * of most accounting programs reads them:
 *
 * ```csv
 * date,entry,account,debit,credit,currency,narration
 * 2026-12-01,po_1,Assets:Processor,114.98,,CAD,Payout po_1
 * ```
 *
 * A cell a spreadsheet would run as a formula — one that starts with `=`, `+`, `-`, `@`, one of these signs in full
 * width, a tab, a carriage return or a line feed — is written behind a `'`, as OWASP advises against CSV injection.
 */
final readonly class CsvJournalFormat implements JournalFormat
{
    public const array HEADER = ['date', 'entry', 'account', 'debit', 'credit', 'currency', 'narration'];

    #[Override]
    public function name(): string
    {
        return 'csv';
    }

    #[Override]
    public function write(array $entries): string
    {
        $rows = [self::HEADER];

        foreach ($entries as $entry) {
            foreach ($entry->postings as $posting) {
                $amount = $posting->amount->abs()->toDecimal();
                $rows[] = [
                    $entry->date->format('Y-m-d'),
                    $entry->reference,
                    $posting->account->name,
                    $posting->isDebit() ? $amount : '',
                    $posting->isDebit() ? '' : $amount,
                    $posting->amount->currency->code,
                    $entry->narration,
                ];
            }
        }

        return implode('', array_map($this->row(...), $rows));
    }

    /**
     * A cell defused against formulas: what a spreadsheet then shows is the text as written.
     */
    public static function cell(string $value): string
    {
        return 1 === preg_match('/^(?:[=+\-@\t\r\n]|\xEF\xBC[\x9D\x8B\x8D\xA0])/', $value) ? "'".$value : $value;
    }

    /**
     * @param list<string> $cells
     */
    private function row(array $cells): string
    {
        return implode(',', array_map(static function (string $cell): string {
            $cell = self::cell($cell);

            return 1 === preg_match('/[",\r\n]/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
        }, $cells))."\r\n";
    }
}
