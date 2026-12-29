<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Infrastructure\Format;

use Override;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Account;

/**
 * Transactions of Beancount, to append to a ledger whose accounts are opened already:
 *
 * ```beancount
 * 2026-12-01 * "Payout po_1"
 *   entry: "po_1"
 *   Assets:Processor  114.98 CAD
 *   Income:Sales  -100.00 CAD
 * ```
 *
 * Beancount knows five kinds of account, the first segment of each name: an account of another kind is refused rather
 * than written into a file Beancount would refuse.
 */
final readonly class BeancountJournalFormat implements JournalFormat
{
    public const array ROOTS = ['Assets', 'Liabilities', 'Equity', 'Income', 'Expenses'];

    #[Override]
    public function name(): string
    {
        return 'beancount';
    }

    #[Override]
    public function write(array $entries): string
    {
        $text = '';

        foreach ($entries as $entry) {
            $text .= \sprintf('%s * "%s"', $entry->date->format('Y-m-d'), $this->quoted($entry->narration))."\n";
            $text .= \sprintf('  entry: "%s"', $this->quoted($entry->reference))."\n";

            foreach ($entry->postings as $posting) {
                $text .= \sprintf('  %s  %s %s', $this->account($posting->account), $posting->amount->toDecimal(), $posting->amount->currency->code)."\n";
            }

            $text .= "\n";
        }

        return $text;
    }

    private function quoted(string $text): string
    {
        return addcslashes($text, '"\\');
    }

    private function account(Account $account): string
    {
        if (!\in_array($account->root(), self::ROOTS, true)) {
            throw InvalidEntry::because(\sprintf('Beancount names an account from Assets, Liabilities, Equity, Income or Expenses: "%s" is none of them.', $account));
        }

        return $account->name;
    }
}
