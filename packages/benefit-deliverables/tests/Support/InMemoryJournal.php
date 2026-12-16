<?php

declare(strict_types=1);

namespace Phil\BenefitDeliverables\Tests\Support;

use DateTimeImmutable;
use Override;
use Phil\BenefitDeliverables\Contract\ExportJournal;
use Phil\BenefitDeliverables\Export\ExportRecord;
use RuntimeException;

final class InMemoryJournal implements ExportJournal
{
    /** @var array<string, ExportRecord> */
    public array $records = [];

    /** @var list<int> the limit of each read of the expired exports */
    public array $limits = [];

    /** @var list<string> the exports whose erasure was noted, in order */
    public array $erasures = [];

    /** Refuses a record that counts rows, as a database gone away between the reservation and the end would. */
    public bool $refuseCounted = false;

    #[Override]
    public function record(ExportRecord $record): void
    {
        if ($this->refuseCounted && $record->rows > 0) {
            throw new RuntimeException('The journal is gone.');
        }

        $this->records[$record->id] = $record;
    }

    #[Override]
    public function find(string $id): ?ExportRecord
    {
        return $this->records[$id] ?? null;
    }

    #[Override]
    public function expired(DateTimeImmutable $at, int $limit): array
    {
        $this->limits[] = $limit;
        $expired = array_filter($this->records, static fn (ExportRecord $record): bool => !$record->fileErasedAt instanceof DateTimeImmutable && $record->expiresAt < $at);

        return \array_slice(array_values($expired), 0, $limit);
    }

    #[Override]
    public function fileErased(string $id, DateTimeImmutable $at): void
    {
        $this->erasures[] = $id;

        if (isset($this->records[$id])) {
            $this->records[$id] = $this->records[$id]->withFileErasedAt($at);
        }
    }
}
