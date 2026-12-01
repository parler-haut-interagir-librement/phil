<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Infrastructure\Scheduler;

use Override;
use Phil\SchedulingPollBundle\Application\Message\CloseDuePolls;
use Phil\SchedulingPollBundle\Application\Message\EraseRespondents;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The bundle's schedule, `phil_scheduling_poll`: the polls past their deadline closed at the frequency of the
 * configuration, and the names and addresses past their delay erased every hour. Its state and its lock come from
 * `scheduler.schedules.phil_scheduling_poll`, which the bundle makes stateful; the handlers are idempotent all the
 * same.
 */
final readonly class SchedulingPollSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_scheduling_poll';

    public function __construct(
        private string $frequency = '5 minutes',
        private string $erasure = '1 hour',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(
            RecurringMessage::every($this->frequency, new CloseDuePolls()),
            RecurringMessage::every($this->erasure, new EraseRespondents()),
        );
    }
}
