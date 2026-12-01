<?php

declare(strict_types=1);

namespace Phil\SurveyBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\SurveyBundle\Application\Message\PurgeSurveyResponses;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_survey`, run by `messenger:consume scheduler_phil_survey`: the purge of the responses past their
 * retention every day at the configured time and time zone. Its state and its lock come from
 * `scheduler.schedules.phil_survey`, which the bundle makes stateful.
 */
final class SurveySchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_survey';

    private ?Schedule $schedule = null;

    /**
     * @param string $at the time of the purge, `HH:MM`
     */
    public function __construct(
        private readonly string $at = '03:45',
        private readonly string $timezone = 'UTC',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        return $this->schedule ??= new Schedule()->add(RecurringMessage::every('1 day', new PurgeSurveyResponses(), new DateTimeImmutable($this->at, new DateTimeZone($this->timezone))));
    }
}
