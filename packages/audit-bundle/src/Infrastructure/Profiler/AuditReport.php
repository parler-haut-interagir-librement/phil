<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Profiler;

/**
 * What the collector keeps of a request, as the profiler stores it.
 *
 * @phpstan-type RecordedRow array{segment: string, sequence: int, kind: string, recorded_at: string, action: ?string, actor: ?string, subject: ?string, tenant: ?string, hash: string}
 */
final readonly class AuditReport
{
    /**
     * @param list<RecordedRow> $rows  the first rows recorded
     * @param int               $count every row recorded
     */
    public function __construct(
        public array $rows,
        public int $count,
    ) {
    }
}
