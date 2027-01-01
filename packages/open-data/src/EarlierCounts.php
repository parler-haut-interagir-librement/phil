<?php

declare(strict_types=1);

namespace Phil\OpenData;

/**
 * The counts an earlier version of an aggregate shows, read from its file: what a reader puts beside a new version to
 * work out a count that either of them suppresses.
 */
final readonly class EarlierCounts
{
    /** @var array<string, ?int> the counts by the key of their row, `null` where suppressed */
    private array $byKey;

    /**
     * @param string             $day        the day of the version
     * @param list<list<string>> $dimensions the cells of the dimensions of each row
     * @param list<?int>         $counts     the count of each row, in the same order
     */
    public function __construct(
        public string $day,
        public array $dimensions,
        public array $counts,
    ) {
        $this->byKey = array_combine(array_map(self::key(...), $dimensions), $counts);
    }

    /**
     * The counts of a version, or null when it is withdrawn or its columns are not those of the dataset today: its rows
     * then have no counterpart.
     */
    public static function of(Version $version, Dataset $dataset): ?self
    {
        $rows = null === $version->csv ? [] : Csv::read($version->csv);

        if (array_shift($rows) !== array_map(static fn (Field $field): string => $field->name, $dataset->fields)) {
            return null;
        }

        return new self(
            $version->day,
            array_map(static fn (array $row): array => \array_slice($row, 0, -1), $rows),
            array_map(static fn (array $row): ?int => '' === end($row) ? null : (int) end($row), $rows),
        );
    }

    /**
     * @param list<string> $dimensions
     */
    public static function key(array $dimensions): string
    {
        return json_encode($dimensions, \JSON_THROW_ON_ERROR);
    }

    public function shows(string $key, int $count): bool
    {
        return ($this->byKey[$key] ?? null) === $count;
    }

    /**
     * @param list<string> $keys
     * @param list<int>    $counts the count of each key, in the same order
     */
    public function showsOneUnder(int $threshold, array $keys, array $counts): bool
    {
        return array_any($keys, fn (string $key, int $row): bool => $counts[$row] > 0 && $counts[$row] < $threshold && $this->shows($key, $counts[$row]));
    }

    public function showsAnother(string $key, int $count): bool
    {
        return isset($this->byKey[$key]) && $this->byKey[$key] !== $count;
    }

    public function suppresses(string $key): bool
    {
        return \array_key_exists($key, $this->byKey) && null === $this->byKey[$key];
    }
}
