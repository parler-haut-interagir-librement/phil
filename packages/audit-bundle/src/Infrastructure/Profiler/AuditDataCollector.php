<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Infrastructure\Profiler;

use Override;
use Phil\AuditBundle\Application\Contract\AuditNotifier;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Subject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\HttpKernel\DataCollector\LateDataCollectorInterface;
use Throwable;

/**
 * The rows the trail recorded during a request, in the Symfony profiler: their place, kind, facts and hash, never their
 * payload, which may hold commitments of personal values. It stands as the trail's `AuditNotifier` in debug, and passes
 * each row on to the application's own notifier. Collected late, so that the rows recorded once the response is sent
 * — a flush or a message in `kernel.terminate` — are there too.
 *
 * @phpstan-import-type RecordedRow from AuditReport
 */
final class AuditDataCollector extends DataCollector implements AuditNotifier, LateDataCollectorInterface
{
    public const string TEMPLATE = '@PhilAudit/profiler/collector.html.twig';

    public const string NAME = 'phil_audit';

    /** The rows kept for the panel; a request that records more is said to, and counted. */
    public const int MAX_ROWS = 200;

    /** @var list<RecordedRow> */
    private array $recorded = [];

    private int $count = 0;

    public function __construct(
        private readonly ?AuditNotifier $inner = null,
    ) {
    }

    #[Override]
    public function recorded(AuditRow $row): void
    {
        ++$this->count;

        if (\count($this->recorded) < self::MAX_ROWS) {
            $subject = $row->facts->subject;
            $this->recorded[] = [
                'segment' => $row->segment,
                'sequence' => $row->sequence,
                'kind' => $row->kind->value,
                'recorded_at' => $row->instant(),
                'action' => $row->facts->action,
                'actor' => $row->facts->actor,
                'subject' => $subject instanceof Subject ? $subject->type.':'.$subject->id : null,
                'tenant' => $row->facts->tenant,
                'hash' => $row->hash,
            ];
        }

        $this->inner?->recorded($row);
    }

    #[Override]
    public function collect(Request $request, Response $response, ?Throwable $exception = null): void
    {
    }

    #[Override]
    public function lateCollect(): void
    {
        $this->data = ['report' => new AuditReport($this->recorded, $this->count)];
    }

    #[Override]
    public function reset(): void
    {
        $this->data = [];
        $this->recorded = [];
        $this->count = 0;
    }

    #[Override]
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @return list<RecordedRow>
     */
    public function rows(): array
    {
        return $this->report()->rows;
    }

    /**
     * Every row recorded during the request, those beyond {@see self::MAX_ROWS} included.
     */
    public function count(): int
    {
        return $this->report()->count;
    }

    private function report(): AuditReport
    {
        $report = $this->data['report'] ?? null;

        return $report instanceof AuditReport ? $report : new AuditReport([], 0);
    }
}
