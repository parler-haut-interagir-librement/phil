<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Scheduler;

use Override;
use Phil\SearchConsoleBundle\Application\Message\CopySearchConsole;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_search_console` of Symfony Scheduler: a `CopySearchConsole` naming each scheduled property, every
 * `every` from its `from`. Run it with `messenger:consume scheduler_phil_search_console`.
 */
final readonly class CopyScheduleProvider implements ScheduleProviderInterface
{
    public const string NAME = 'phil_search_console';

    /**
     * @param array<string, array{every: string, from: string}> $schedules by property name
     */
    public function __construct(
        private array $schedules,
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        $schedule = new Schedule();

        foreach ($this->schedules as $property => $when) {
            $schedule->add(RecurringMessage::every($when['every'], new CopySearchConsole($property), $when['from']));
        }

        return $schedule;
    }
}
