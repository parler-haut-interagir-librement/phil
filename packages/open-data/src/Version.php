<?php

declare(strict_types=1);

namespace Phil\OpenData;

use DateTimeImmutable;

/**
 * A dated snapshot of a dataset, never rewritten: a correction is a later version.
 *
 * Once withdrawn, its CSV is gone and only what tells what was published remains: its day, size, row count and hash.
 * An aggregate whose anonymization failed is personal information again, which nothing keeps without a purpose.
 */
final readonly class Version
{
    /**
     * @param string       $day        the day of the snapshot, `YYYY-MM-DD`
     * @param ?string      $csv        the file, `null` once withdrawn
     * @param int          $suppressed the counts suppressed, small ones and those that would give them away
     * @param list<string> $withdrew   the days of the versions withdrawn by the publication of this one
     */
    public function __construct(
        public string $datasetId,
        public string $day,
        public DateTimeImmutable $publishedAt,
        public ?string $csv,
        public string $sha256,
        public int $bytes,
        public int $rows,
        public int $suppressed,
        public ?DateTimeImmutable $withdrawnAt = null,
        public ?string $withdrawalReason = null,
        public array $withdrew = [],
    ) {
    }

    /**
     * @param list<string> $withdrew
     */
    public static function of(string $datasetId, string $day, DateTimeImmutable $publishedAt, string $csv, int $rows, int $suppressed, array $withdrew = []): self
    {
        return new self($datasetId, $day, $publishedAt, $csv, hash('sha256', $csv), \strlen($csv), $rows, $suppressed, withdrew: $withdrew);
    }

    public function isWithdrawn(): bool
    {
        return $this->withdrawnAt instanceof DateTimeImmutable;
    }

    public function withdrawn(DateTimeImmutable $at, string $reason): self
    {
        return new self($this->datasetId, $this->day, $this->publishedAt, null, $this->sha256, $this->bytes, $this->rows, $this->suppressed, $at, $reason, $this->withdrew);
    }
}
