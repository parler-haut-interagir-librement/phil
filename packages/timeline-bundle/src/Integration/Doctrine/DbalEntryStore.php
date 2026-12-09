<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Integration\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Types;
use Override;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\Exception\TimelineExceptionInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use Phil\TimelineBundle\Integration\Doctrine\Exception\StoredEntryUnreadable;

/**
 * The entries written by hand, one row each in {@see TimelineTables::entries()}. A row read back is checked by the
 * rules of the package again: a row changed by hand into a value the bundle does not write is refused.
 */
final readonly class DbalEntryStore implements EntryStoreInterface
{
    private const string COLUMNS = 'id, title, date, end_date, thread, summary, url, place_id, place_label, latitude, longitude';

    private string $table;

    public function __construct(
        private Connection $connection,
        string $prefix = TimelineTables::DEFAULT_PREFIX,
    ) {
        $this->table = TimelineTables::entries($prefix);
    }

    #[Override]
    public function save(string $timeline, Entry $entry): void
    {
        $row = [
            'title' => $entry->title,
            'date' => $entry->date->toString(),
            'end_date' => $entry->end?->toString(),
            'sort_key' => $entry->date->sortKey(),
            'thread' => $entry->thread,
            'summary' => $entry->summary,
            'url' => $entry->url,
            'place_id' => $entry->place?->id,
            'place_label' => $entry->place?->label,
            'latitude' => $entry->place?->latitude,
            'longitude' => $entry->place?->longitude,
        ];

        $this->connection->transactional(function (Connection $connection) use ($timeline, $entry, $row): void {
            $connection->delete($this->table, ['timeline' => $timeline, 'id' => $entry->id]);
            $connection->insert($this->table, ['timeline' => $timeline, 'id' => $entry->id, ...$row]);
        });
    }

    #[Override]
    public function remove(string $timeline, string $id): bool
    {
        return 0 < $this->connection->delete($this->table, ['timeline' => $timeline, 'id' => $id]);
    }

    #[Override]
    public function find(string $timeline, string $id): ?Entry
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE timeline = ? AND id = ?',
            [$timeline, $id],
        );

        return false === $row ? null : $this->entry($timeline, $row);
    }

    #[Override]
    public function entries(string $timeline, int $limit): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.$this->table.' WHERE timeline = ? ORDER BY sort_key, id LIMIT ?',
            [$timeline, $limit],
            [ParameterType::STRING, ParameterType::INTEGER],
        );

        return array_map(fn (array $row): Entry => $this->entry($timeline, $row), $rows);
    }

    #[Override]
    public function clear(string $timeline): int
    {
        return (int) $this->connection->delete($this->table, ['timeline' => $timeline]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entry(string $timeline, array $row): Entry
    {
        $id = $this->text($row['id']) ?? '';

        try {
            $placeId = $this->text($row['place_id']);
            $end = $this->text($row['end_date']);

            return new Entry(
                $id,
                $this->text($row['title']) ?? '',
                FuzzyDate::parse($this->text($row['date']) ?? ''),
                null === $end ? null : FuzzyDate::parse($end),
                $this->text($row['thread']),
                $this->text($row['summary']),
                $this->text($row['url']),
                null === $placeId ? null : new Place($placeId, $this->text($row['place_label']) ?? '', $this->number($row['latitude']), $this->number($row['longitude'])),
            );
        } catch (TimelineExceptionInterface $timelineException) {
            throw StoredEntryUnreadable::row($this->table, $timeline, $id, $timelineException);
        }
    }

    private function text(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private function number(mixed $value): ?float
    {
        $number = $this->connection->convertToPHPValue($value, Types::FLOAT);

        return \is_float($number) ? $number : null;
    }
}
