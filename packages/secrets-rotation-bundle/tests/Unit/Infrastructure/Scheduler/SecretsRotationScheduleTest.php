<?php

declare(strict_types=1);

namespace Phil\SecretsRotationBundle\Tests\Unit\Infrastructure\Scheduler;

use DateTimeImmutable;
use Phil\SecretsRotationBundle\Application\AdvanceSecrets;
use Phil\SecretsRotationBundle\Infrastructure\Scheduler\SecretsRotationSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;

#[CoversClass(SecretsRotationSchedule::class)]
final class SecretsRotationScheduleTest extends TestCase
{
    public function testEverySecretAdvancesOnceADay(): void
    {
        $messages = new SecretsRotationSchedule()->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        self::assertSame('every 1 day', (string) $messages[0]->getTrigger());
        self::assertEquals([new AdvanceSecrets()], iterator_to_array($messages[0]->getMessages(new MessageContext('n', 'i', $messages[0]->getTrigger(), new DateTimeImmutable()))));
    }
}
