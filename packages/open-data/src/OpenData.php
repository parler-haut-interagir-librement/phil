<?php

declare(strict_types=1);

namespace Phil\OpenData;

use DateTimeImmutable;
use Phil\OpenData\Contract\AnonymizationStatuses;
use Phil\OpenData\Contract\VersionStore;
use Phil\OpenData\Exception\InvalidOpenData;
use Phil\OpenData\Exception\PublicationRefused;

/**
 * Publishes the dated versions of the declared datasets, and withdraws the aggregates whose anonymization no longer
 * holds.
 *
 * An aggregate of personal information is published only while its line of the register of anonymizations says it
 * is anonymized; once its reassessment fails (section 8 of the Québec regulation, chapter A-2.1, r. 0.1), `review()`
 * withdraws it with every dated version. An overdue reassessment withdraws it too, unless the application chose
 * otherwise: nothing shows that the information is still anonymized.
 *
 * The library holds no state of its own and reads no clock: the application gives it the store and the moment.
 */
final readonly class OpenData
{
    /** @var array<string, Dataset> */
    private array $datasets;

    /**
     * @param list<Dataset> $datasets
     *
     * @throws InvalidOpenData when two datasets share an id
     */
    public function __construct(
        array $datasets,
        private VersionStore $versions,
        private AnonymizationStatuses $anonymizations,
        private bool $withdrawWhenOverdue = true,
    ) {
        $byId = [];

        foreach ($datasets as $dataset) {
            if (isset($byId[$dataset->id])) {
                throw InvalidOpenData::because(\sprintf('two datasets share the id "%s"', $dataset->id));
            }

            $byId[$dataset->id] = $dataset;
        }

        $this->datasets = $byId;
    }

    /**
     * @throws PublicationRefused when no dataset has that id
     */
    public function dataset(string $id): Dataset
    {
        return $this->datasets[$id] ?? throw PublicationRefused::because(\sprintf('no dataset has the id "%s"', $id));
    }

    /**
     * Publishes the rows of a dataset as its version of the day.
     *
     * Once the threshold of an aggregate has risen, a version still published may show a count that is now too small: it
     * is withdrawn with the publication, and `Version::$withdrew` names its day.
     *
     * @param string                         $day  the day of the snapshot, `YYYY-MM-DD`, after the latest version and not after `$now`
     * @param iterable<array<string, mixed>> $rows each row keyed by field name, every field given
     *
     * @throws PublicationRefused when the dataset is unknown, the day comes too early or too late, or the anonymization
     *                            of an aggregate is not established, or a version still published gives one of its
     *                            suppressed counts away without showing it
     * @throws InvalidOpenData    when the day is not a date, a row misses a field, adds one, holds a cell its field
     *                            refuses, or repeats the dimensions of another row of an aggregate
     */
    public function publish(string $datasetId, string $day, iterable $rows, DateTimeImmutable $now): Version
    {
        $dataset = $this->dataset($datasetId);
        if (!Field::isDay($day)) {
            throw InvalidOpenData::because('the day of a version is a date in the form YYYY-MM-DD');
        }

        if ($day > $now->format('Y-m-d')) {
            throw PublicationRefused::because(\sprintf('the day %s is still to come', $day));
        }

        $latest = $this->versions->versions($datasetId)[0] ?? null;

        if (null !== $latest && $latest->day >= $day) {
            throw PublicationRefused::because(\sprintf('the dataset "%s" has a version of %s, and a version is never rewritten', $datasetId, $latest->day));
        }

        if ($dataset->isAggregate()) {
            $this->checkAnonymised($dataset, $now);
        }

        $cells = $this->cells($dataset, $rows);
        $suppressed = 0;
        $outdated = [];

        if ($dataset->isAggregate()) {
            [$cells, $suppressed, $outdated] = $this->suppressed($dataset, $cells);
        }

        $version = Version::of($datasetId, $day, $now, Csv::write($dataset->fields, $cells), \count($cells), $suppressed, $outdated);
        $reason = \sprintf('It shows a count under %d, the threshold of the version of %s.', $dataset->threshold, $day);
        $this->versions->add($version, array_values(array_map(
            static fn (Version $earlier): Version => $earlier->withdrawn($now, $reason),
            array_filter($this->versions->versions($datasetId), static fn (Version $earlier): bool => \in_array($earlier->day, $outdated, true)),
        )));

        return $version;
    }

    /**
     * Withdraws every aggregate whose anonymization no longer holds on `$now`, each with all its versions.
     *
     * @return list<Withdrawal> the datasets withdrawn now, not those withdrawn before
     */
    public function review(DateTimeImmutable $now): array
    {
        $withdrawals = [];

        foreach ($this->datasets as $dataset) {
            if (!$dataset->isAggregate()) {
                continue;
            }

            $status = $this->anonymizations->statusOf((string) $dataset->anonymizationId, $now);

            if (AnonymizationStatus::Anonymised === $status || (AnonymizationStatus::ReassessmentDue === $status && !$this->withdrawWhenOverdue)) {
                continue;
            }

            $withdrawal = $this->withdraw($dataset->id, $now, \sprintf('Its anonymization is %s in the register of anonymizations.', str_replace('-', ' ', $status->value)), $status);

            if ($withdrawal->versions > 0) {
                $withdrawals[] = $withdrawal;
            }
        }

        return $withdrawals;
    }

    /**
     * Withdraws a dataset with all its versions: each keeps its day, size, row count and hash, never its file. A later
     * version may publish it again.
     *
     * @throws PublicationRefused when the dataset is unknown
     * @throws InvalidOpenData    when the reason is empty or longer than 500 characters
     */
    public function withdraw(string $datasetId, DateTimeImmutable $now, string $reason, ?AnonymizationStatus $status = null): Withdrawal
    {
        $this->dataset($datasetId);

        if (1 !== preg_match('/\A[^\x00-\x1F\x7F]{1,500}\z/u', $reason) || trim($reason) !== $reason) {
            throw InvalidOpenData::because('the reason of a withdrawal holds 1 to 500 printable characters, without spaces around them');
        }

        $count = 0;

        foreach ($this->versions->versions($datasetId) as $version) {
            if (!$version->isWithdrawn()) {
                $this->versions->replace($version->withdrawn($now, $reason));
                ++$count;
            }
        }

        return new Withdrawal($datasetId, $reason, $count, $status);
    }

    /**
     * The version of a day, withdrawn or not: a withdrawn one has no CSV, and its address answers 410 Gone.
     */
    public function version(string $datasetId, string $day): ?Version
    {
        foreach ($this->versions->versions($datasetId) as $version) {
            if ($version->day === $day) {
                return $version;
            }
        }

        return null;
    }

    /**
     * @return list<Version> the versions of the dataset, the latest day first, withdrawn ones included
     */
    public function history(string $datasetId): array
    {
        return $this->versions->versions($datasetId);
    }

    /**
     * The datasets with a version still published, in the order they were declared.
     *
     * @return list<PublishedDataset>
     */
    public function published(): array
    {
        $published = [];

        foreach ($this->datasets as $dataset) {
            $shown = array_filter($this->versions->versions($dataset->id), static fn (Version $version): bool => !$version->isWithdrawn());

            if ([] !== $shown) {
                $published[] = new PublishedDataset($dataset, reset($shown), end($shown)->day);
            }
        }

        return $published;
    }

    private function checkAnonymised(Dataset $dataset, DateTimeImmutable $now): void
    {
        $status = $this->anonymizations->statusOf((string) $dataset->anonymizationId, $now);

        if (AnonymizationStatus::Anonymised !== $status) {
            throw PublicationRefused::because(\sprintf('the aggregate "%s" is drawn from personal information, and its line "%s" of the register of anonymizations is %s', $dataset->id, $dataset->anonymizationId, str_replace('-', ' ', $status->value)));
        }
    }

    /**
     * @param iterable<array<string, mixed>> $rows
     *
     * @return list<list<string>>
     */
    private function cells(Dataset $dataset, iterable $rows): array
    {
        $names = array_map(static fn (Field $field): string => $field->name, $dataset->fields);
        $sorted = $names;
        sort($sorted);
        $cells = [];

        foreach ($rows as $row) {
            $keys = array_keys($row);
            sort($keys);

            if ($keys !== $sorted) {
                throw InvalidOpenData::because(\sprintf('row %d of "%s" gives exactly the fields %s', \count($cells) + 1, $dataset->id, implode(', ', $names)));
            }

            $cells[] = array_map(static fn (Field $field): string => $field->cell($row[$field->name]), $dataset->fields);
        }

        return $cells;
    }

    /**
     * @param list<list<string>> $cells
     *
     * @return array{list<list<string>>, int, list<string>} the cells, how many are suppressed, and the days of the versions to withdraw
     */
    private function suppressed(Dataset $dataset, array $cells): array
    {
        $countColumn = \count($dataset->fields) - 1;
        $dimensions = [];
        $counts = [];
        $seen = [];

        foreach ($cells as $index => $row) {
            $count = $row[$countColumn];

            if ('' === $count || str_starts_with($count, '-')) {
                throw InvalidOpenData::because(\sprintf('row %d of "%s" gives a count of zero or more', $index + 1, $dataset->id));
            }

            $key = \array_slice($row, 0, $countColumn);
            $encoded = json_encode($key, \JSON_THROW_ON_ERROR);

            if (isset($seen[$encoded])) {
                throw InvalidOpenData::because(\sprintf('row %d of "%s" repeats the dimensions of row %d', $index + 1, $dataset->id, $seen[$encoded] + 1));
            }

            $seen[$encoded] = $index;
            $dimensions[] = array_map(Csv::written(...), $dataset->dimensions(), $key);
            $counts[] = (int) $count;
        }

        $keys = array_map(EarlierCounts::key(...), $dimensions);
        $kept = [];
        $outdated = [];

        foreach ($this->earlier($dataset) as $earlier) {
            if ($earlier->showsOneUnder($dataset->threshold, $keys, $counts)) {
                $outdated[] = $earlier->day;
            } else {
                $kept[] = $earlier;
            }
        }

        $result = new SmallCellSuppression($dataset->threshold)->apply($dimensions, $counts, $kept);

        $cells = array_map(
            static fn (array $row, ?int $count): array => [...\array_slice($row, 0, $countColumn), null === $count ? '' : (string) $count],
            $cells,
            $result['counts'],
        );

        return [$cells, $result['primary'] + $result['complementary'], $outdated];
    }

    /**
     * @return list<EarlierCounts> what the versions still published show
     */
    private function earlier(Dataset $dataset): array
    {
        $earlier = [];

        foreach ($this->versions->versions($dataset->id) as $version) {
            $counts = EarlierCounts::of($version, $dataset);

            if ($counts instanceof EarlierCounts) {
                $earlier[] = $counts;
            }
        }

        return $earlier;
    }
}
