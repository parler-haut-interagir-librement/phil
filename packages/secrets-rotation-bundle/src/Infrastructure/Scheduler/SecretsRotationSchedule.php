<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Infrastructure\Scheduler;

use Override;
use Phil\SecretsRotationBundle\Application\AdvanceSecrets;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

/**
 * The schedule `phil_secrets_rotation`, run by `messenger:consume scheduler_phil_secrets_rotation`: once a day, every
 * step that is due for every secret.
 */
final readonly class SecretsRotationSchedule implements ScheduleProviderInterface
{
    public const string NAME = 'phil_secrets_rotation';

    private const string DAILY = '1 day';

    #[Override]
    public function getSchedule(): Schedule
    {
        return new Schedule()->add(RecurringMessage::every(self::DAILY, new AdvanceSecrets()));
    }
}
