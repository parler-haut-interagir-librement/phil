<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Override;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;

/**
 * The rows of an audit trail, in memory.
 */
final class Trail implements AuditRowRepository
{
    /** @var list<AuditRow> */
    public array $rows = [];

    #[Override]
    public function first(string $segment): ?AuditRow
    {
        return $this->rows($segment)[0] ?? null;
    }

    #[Override]
    public function head(string $segment): ?AuditRow
    {
        return array_last($this->rows($segment));
    }

    #[Override]
    public function append(AuditRow $row): void
    {
        $this->rows[] = $row;
    }

    /**
     * @return list<AuditRow>
     */
    #[Override]
    public function rows(string $segment): array
    {
        return array_values(array_filter($this->rows, static fn (AuditRow $row): bool => $segment === $row->segment));
    }

    #[Override]
    public function rowsAfter(string $segment, int $sequence, int $limit): array
    {
        return \array_slice($this->rows($segment), $sequence, $limit);
    }

    #[Override]
    public function segments(): array
    {
        return array_values(array_unique(array_map(static fn (AuditRow $row): string => $row->segment, $this->rows)));
    }
}
