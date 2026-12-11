<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Fixture;

use DateTimeImmutable;
use Override;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\RowKind;
use Phil\AuditBundle\Domain\Contract\AuditLogReader;
use Phil\AuditBundle\Domain\Read\AuditPage;
use Phil\AuditBundle\Domain\Read\AuditQuery;
use Phil\AuditBundle\Domain\Read\Cursor;

/**
 * A log of phil/audit-bundle over rows given in the order they were recorded, read the latest first a page at a time,
 * that keeps the queries it answers.
 */
final class RecordingAuditLogReader implements AuditLogReader
{
    /** @var list<AuditQuery> */
    public array $queries = [];

    /** @var list<AuditRow> */
    private array $rows = [];

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4?: string}> $rows segment, instant, action, actor,
     *                                                                                  and the payload, `payload` if left out
     */
    public function __construct(array $rows)
    {
        $heads = [];

        foreach ($rows as $row) {
            [$segment, $at, $action, $actor] = $row;
            $heads[$segment] = AuditRow::append($heads[$segment] ?? null, $segment, RowKind::Event, new DateTimeImmutable($at), 'v1', $row[4] ?? 'payload', Facts::of($action, $actor));
            $this->rows[] = $heads[$segment];
        }
    }

    #[Override]
    public function page(AuditQuery $query): AuditPage
    {
        $this->queries[] = $query;
        $rows = array_values(array_filter(array_reverse($this->rows), static fn (AuditRow $row): bool => $query->matches($row) && $query->isAfterCursor($row)));
        $page = \array_slice($rows, 0, $query->limit);
        $last = array_last($page);

        return new AuditPage($page, \count($rows) > $query->limit && $last instanceof AuditRow ? Cursor::after($last) : null);
    }

    #[Override]
    public function row(string $segment, int $sequence): ?AuditRow
    {
        return null;
    }
}
