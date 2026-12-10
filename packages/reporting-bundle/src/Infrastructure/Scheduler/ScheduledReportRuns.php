<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Scheduler;

use Override;
use Phil\ReportingBundle\Application\Message\RunScheduledReport;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\MessageProviderInterface;

/**
 * The run of a schedule at each of its triggers, with the moment it was due: a run Messenger delivers again keeps it,
 * and two workers give the same one.
 *
 * @internal
 */
final readonly class ScheduledReportRuns implements MessageProviderInterface
{
    public function __construct(
        private string $schedule,
    ) {
    }

    #[Override]
    public function getMessages(MessageContext $context): iterable
    {
        yield new RunScheduledReport($this->schedule, $context->triggeredAt);
    }

    #[Override]
    public function getId(): string
    {
        return $this->schedule;
    }
}
