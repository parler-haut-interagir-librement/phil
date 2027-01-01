<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Export;

use DateInterval;
use DateTimeImmutable;
use Generator;
use Phil\Address\Address;
use Phil\Address\AddressField;
use Phil\Address\AddressValidator;
use Phil\Address\AddressViolation;
use Phil\Address\Violation;
use Phil\BenefitDeliverables\Checklist;
use Phil\BenefitDeliverables\ChecklistItem;
use Phil\BenefitDeliverables\Contract\DeliveryAddressProvider;
use Phil\BenefitDeliverables\Contract\ExportFileStore;
use Phil\BenefitDeliverables\Contract\ExportJournal;
use Phil\BenefitDeliverables\Exception\ExportRefused;
use Phil\BenefitDeliverables\Exception\InvalidDeliverable;
use Phil\BenefitDeliverables\Period;
use Phil\Spreadsheet\Column;
use Phil\Spreadsheet\Contract\SpreadsheetWriter;
use Phil\Spreadsheet\Csv\CsvWriter;
use Phil\Spreadsheet\Headings;
use Phil\Spreadsheet\Workbook;
use Phil\Spreadsheet\WriteOptions;
use SensitiveParameter;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * The shipping export of a benefit that ships an object: a CSV file of the deliverables still to be served, with only
 * what the shipper needs, kept a short while, downloaded through a signed link.
 *
 * - **Minimal**: each row holds the recipient's name, the lines of the address, the city, the region, the postal code,
 *   the country and the code of the benefit. Never the member's email address, identifier or tier.
 * - **Guarded**: the file is written by `phil/spreadsheet`, which keeps as text a value a spreadsheet would run as a
 *   formula.
 * - **Journaled**: each export is recorded, who asked for it, when, how many rows, how many members were left out for
 *   want of an address, how many rows have an incomplete one: those rows stay in the file.
 * - **Short-lived**: the link and the file expire after `$ttlSeconds`; `purge()` erases the files expired, the records
 *   staying as the trace. The record is reserved before the file is written, so that a file whose export stopped
 *   halfway expires all the same, and `purge()` erases as well any file older than a day, or the threshold given.
 *   An export refused while its file is written stays in the journal as `ExportStatus::Refused`.
 * - **Withdrawn on demand**: `withdraw()` erases the file of one export at once, an address in it corrected since.
 */
final readonly class ShippingExports
{
    /** How many members each read of the checklist and of the addresses covers. */
    private const int BATCH = 500;

    /** The longest an export lasts, in seconds, and how old a file the purge erases by default. */
    private const int LONGEST_LIFE = 86_400;

    /** The oldest a file may grow before the purge erases it, whatever the journal says of it: 30 days. */
    private const int LONGEST_KEPT = 2_592_000;

    /**
     * @param int $ttlSeconds                 how long the link and the file of an export last, 60 seconds to a day
     * @param int $maxRows                    the most rows an export holds
     * @param int $eraseFilesOlderThanSeconds how old a file `purge()` erases whatever the journal says of it, from
     *                                        `$ttlSeconds` to 30 days: more than a day when the servers sharing the
     *                                        directory do not agree on the time
     */
    public function __construct(
        private Checklist $checklist,
        private DeliveryAddressProvider $addresses,
        private ExportJournal $journal,
        private ExportFileStore $files,
        private DownloadLinks $links,
        private int $ttlSeconds = 3_600,
        private int $maxRows = 50_000,
        private SpreadsheetWriter $writer = new CsvWriter(),
        private int $eraseFilesOlderThanSeconds = self::LONGEST_LIFE,
    ) {
        if ($ttlSeconds < 60 || $ttlSeconds > self::LONGEST_LIFE) {
            throw InvalidDeliverable::because('An export lasts 60 seconds to a day.');
        }

        if ($maxRows < 1 || $maxRows > 1_000_000) {
            throw InvalidDeliverable::because('An export holds 1 to 1000000 rows at most.');
        }

        // Shorter than the life of an export, the purge would erase files still owed to someone.
        if ($eraseFilesOlderThanSeconds < $ttlSeconds || $eraseFilesOlderThanSeconds > self::LONGEST_KEPT) {
            throw InvalidDeliverable::because('The purge erases files older than the life of an export, 30 days at most.');
        }
    }

    /**
     * Writes the export of the deliverables of `$benefit` still to be served in `$period`, records it, and returns
     * it with the token of its download link.
     *
     * @param string $requestedBy the identifier of the person on the team who asks for it
     */
    public function export(Period $period, string $benefit, string $requestedBy, DateTimeImmutable $at): ExportResult
    {
        $id = Uuid::v7()->toRfc4122();
        $expiresAt = $at->add(new DateInterval(\sprintf('PT%dS', $this->ttlSeconds)));
        $reservation = new ExportRecord($id, $period, $benefit, $requestedBy, $at, $expiresAt, 0, 0, null, ExportStatus::Reserved);
        $this->journal->record($reservation);
        $counts = new ExportCounts();
        $columns = [
            new Column('name'),
            new Column('address_line_1'),
            new Column('address_line_2'),
            new Column('address_line_3'),
            new Column('city'),
            new Column('region'),
            new Column('postal_code'),
            new Column('country'),
            new Column('deliverable'),
        ];

        try {
            $this->files->write($id, function (mixed $stream) use ($period, $benefit, $counts, $columns): void {
                $this->writer->write(Workbook::single('shipping', $this->rows($period, $benefit, $counts), $columns), $stream, new WriteOptions(Headings::Codes));
            });
        } catch (Throwable $throwable) {
            // The store left no file: the reservation stays as the trace of the attempt.
            $this->journal->record($reservation->refused($at));

            throw $throwable;
        }

        $record = new ExportRecord($id, $period, $benefit, $requestedBy, $at, $expiresAt, $counts->rows, $counts->withoutAddress, incompleteAddresses: $counts->incompleteAddresses);
        $this->journal->record($record);

        return new ExportResult($record, $this->links->sign($id, $expiresAt));
    }

    /**
     * The file of the export the token names, open for reading.
     *
     * @return resource
     *
     * @throws ExportRefused when the token is wrong or expired, the export unknown, or its file erased
     */
    public function download(#[SensitiveParameter] string $token, DateTimeImmutable $at): mixed
    {
        $id = $this->links->verify($token, $at);
        $record = null === $id ? null : $this->journal->find($id);

        if (!$record instanceof ExportRecord || !$record->isAvailable($at)) {
            throw ExportRefused::unavailable();
        }

        return $this->files->open($record->id) ?? throw ExportRefused::unavailable();
    }

    /**
     * Erases the file of the export at once, before it expires, and keeps its record: for a file that holds an address
     * corrected since. Its link hands out nothing from then on; the other exports keep their files, and a copy already
     * downloaded is out of reach.
     *
     * An export still being written is not withdrawn, its file would come after: withdraw it once written.
     *
     * @return bool whether a file was withdrawn; false for an export unknown, not written, or whose file is erased
     */
    public function withdraw(string $id, DateTimeImmutable $at): bool
    {
        $record = $this->journal->find($id);

        if (!$record instanceof ExportRecord || ExportStatus::Written !== $record->status || $record->fileErasedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->files->delete($id);
        $this->journal->fileErased($id, $at);

        return true;
    }

    /**
     * Erases the files of up to `$limit` exports expired at `$at`, then, within the same limit, every file the store
     * last wrote more than `$eraseFilesOlderThanSeconds` before `$at`, a day by default, whatever the journal says of
     * it; run again, it finds nothing left.
     *
     * @return int how many files were erased
     */
    public function purge(DateTimeImmutable $at, int $limit = 500): int
    {
        if ($limit < 1) {
            throw InvalidDeliverable::because('A purge reads one export or more.');
        }

        $erased = 0;

        foreach ($this->journal->expired($at, $limit) as $record) {
            $this->files->delete($record->id);
            $this->journal->fileErased($record->id, $at);
            ++$erased;
        }

        if ($erased >= $limit) {
            return $erased;
        }

        // A file left by a process stopped between writing it and recording it, or by a write cut short, has no
        // record that expires: none is owed to anyone once older than the life of an export.
        foreach ($this->files->eraseWrittenBefore($at->sub(new DateInterval(\sprintf('PT%dS', $this->eraseFilesOlderThanSeconds))), $limit - $erased) as $id) {
            if ($this->journal->find($id) instanceof ExportRecord) {
                $this->journal->fileErased($id, $at);
            }

            ++$erased;
        }

        return $erased;
    }

    /**
     * @return Generator<int, list<string>>
     */
    private function rows(Period $period, string $benefit, ExportCounts $counts): Generator
    {
        $after = null;

        do {
            $page = $this->checklist->remaining($period, $benefit, $after, self::BATCH);
            $members = [];

            foreach ($page->items as $item) {
                if (!$item->benefit->ships) {
                    throw ExportRefused::shipsNothing($benefit);
                }

                $members[] = $item->key->member;
            }

            $addresses = [] === $members ? [] : $this->addresses->addressesOf($members);

            foreach ($page->items as $item) {
                $address = $addresses[$item->key->member] ?? null;

                if (!$address instanceof Address) {
                    ++$counts->withoutAddress;

                    continue;
                }

                if (++$counts->rows > $this->maxRows) {
                    throw ExportRefused::tooManyRows($this->maxRows);
                }

                $recipient = $this->recipient($address);

                if ('' === $recipient || $this->lacksAField($address)) {
                    ++$counts->incompleteAddresses;
                }

                yield $this->row($recipient, $address, $item);
            }

            $after = $page->next;
        } while (null !== $after);
    }

    private function lacksAField(Address $address): bool
    {
        return array_any(AddressValidator::violations($address), static fn (AddressViolation $violation): bool => \in_array($violation->violation, [Violation::Missing, Violation::InvalidPostalCode], true));
    }

    private function recipient(Address $address): string
    {
        $person = implode(' ', array_filter([
            $address->get(AddressField::GivenName),
            $address->get(AddressField::AdditionalName),
            $address->get(AddressField::FamilyName),
        ], static fn (?string $part): bool => null !== $part));

        return '' !== $person ? $person : ($address->get(AddressField::Organization) ?? '');
    }

    /**
     * @return list<string>
     */
    private function row(string $recipient, Address $address, ChecklistItem $item): array
    {
        return [
            $recipient,
            $address->get(AddressField::AddressLine1) ?? '',
            $address->get(AddressField::AddressLine2) ?? '',
            $address->get(AddressField::AddressLine3) ?? '',
            $address->get(AddressField::Locality) ?? '',
            $address->get(AddressField::AdministrativeArea) ?? '',
            $address->get(AddressField::PostalCode) ?? '',
            $address->country,
            $item->benefit->code,
        ];
    }
}
