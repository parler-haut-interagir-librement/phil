<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\TrustLevelsBundle\Application\Message\EvaluateAllMembers;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_trust_levels`, run by `messenger:consume scheduler_phil_trust_levels`: every period from the
 * configured UTC time, an evaluation of every member, so that counts over a window — contributions of the last 90
 * days — lower a level whose member no longer acts.
 */
final readonly class TrustLevelsSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_trust_levels';

    /**
     * @param string $every the period, as `1 day` or `12 hours`
     * @param string $time  the UTC time of day the first run starts at, `HH:MM`
     */
    public function __construct(
        private string $every = '1 day',
        private string $time = '03:00',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        // A time alone is that time today.
        $from = new DateTimeImmutable($this->time, new DateTimeZone('UTC'));

        return new Schedule()->add(RecurringMessage::every($this->every, new EvaluateAllMembers(), $from));
    }
}
