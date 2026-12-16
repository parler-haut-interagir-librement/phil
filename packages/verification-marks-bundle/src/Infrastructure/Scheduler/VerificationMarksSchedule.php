<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Infrastructure\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\VerificationMarksBundle\Application\Message\RecheckMarks;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_verification_marks`, run by `messenger:consume scheduler_phil_verification_marks`: every period
 * from the configured UTC time, one batch of links and domains is checked again.
 */
final readonly class VerificationMarksSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_verification_marks';

    /**
     * @param string $every the period, as `1 hour` or `1 day`
     * @param string $time  the UTC time of day the first run starts at, `HH:MM`
     */
    public function __construct(
        private string $every = '1 hour',
        private string $time = '03:00',
    ) {
    }

    #[Override]
    public function getSchedule(): Schedule
    {
        // A time alone is that time today.
        $from = new DateTimeImmutable($this->time, new DateTimeZone('UTC'));

        return new Schedule()->add(RecurringMessage::every($this->every, new RecheckMarks(), $from));
    }
}
