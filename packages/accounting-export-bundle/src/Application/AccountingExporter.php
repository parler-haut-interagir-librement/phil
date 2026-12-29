<?php

declare(strict_types=1);

namespace Phil\AccountingExportBundle\Application;

use DateTimeImmutable;
use Phil\AccountingExportBundle\Application\Contract\JournalFormat;
use Phil\AccountingExportBundle\Application\Port\PayoutSource;
use Phil\AccountingExportBundle\Domain\Exception\InvalidEntry;
use Phil\AccountingExportBundle\Domain\Service\PayoutJournal;
use Phil\AccountingExportBundle\Domain\ValueObject\ChartOfAccounts;
use Phil\AccountingExportBundle\Domain\ValueObject\JournalEntry;
use Phil\AccountingExportBundle\Domain\ValueObject\Payout;

/**
 * Exports the payouts of a period, one entry each, in the format asked for.
 */
final readonly class AccountingExporter
{
    /** @var array<string, JournalFormat> */
    private array $formats;

    /**
     * @param iterable<JournalFormat> $formats
     */
    public function __construct(
        private PayoutSource $source,
        private ChartOfAccounts $chart,
        iterable $formats,
        private PayoutJournal $journal = new PayoutJournal(),
    ) {
        $named = [];

        foreach ($formats as $format) {
            if (isset($named[$format->name()])) {
                throw InvalidEntry::because(\sprintf('Two formats are named "%s".', $format->name()));
            }

            $named[$format->name()] = $format;
        }

        $this->formats = $named;
    }

    /**
     * @return list<string> the names of the formats, as they were given
     */
    public function formats(): array
    {
        return array_keys($this->formats);
    }

    /**
     * @return list<JournalEntry>
     */
    public function entries(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($to < $from) {
            throw InvalidEntry::because('A period ends on or after the day it starts.');
        }

        $entries = [];

        foreach ($this->source->payouts($from, $to) as $payout) {
            if (isset($entries[$payout->reference])) {
                throw InvalidEntry::because(\sprintf('The payout "%s" is given twice.', $payout->reference));
            }

            $entries[$payout->reference] = $this->entryFor($payout);
        }

        return array_values($entries);
    }

    public function entryFor(Payout $payout): JournalEntry
    {
        return $this->journal->entryFor($payout, $this->chart);
    }

    public function export(DateTimeImmutable $from, DateTimeImmutable $to, string $format): string
    {
        $writer = $this->formats[$format] ?? throw InvalidEntry::because(\sprintf('No format is named "%s": %s.', $format, implode(', ', $this->formats())));

        return $writer->write($this->entries($from, $to));
    }
}
