<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use DateTimeImmutable;
use Phil\AvailabilityBundle\Application\Message\PurgeAvailability;
use Phil\AvailabilityBundle\Application\Message\RefreshHolidays;
use Phil\AvailabilityBundle\Infrastructure\Scheduler\AvailabilitySchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;

#[CoversClass(AvailabilitySchedule::class)]
final class AvailabilityScheduleTest extends TestCase
{
    public function testThePurgeEachNightAndTheFeedsWhenThereAreSome(): void
    {
        self::assertSame([PurgeAvailability::class], array_keys($this->next(false)));

        $next = $this->next(true);
        self::assertSame([PurgeAvailability::class, RefreshHolidays::class], array_keys($next));
        self::assertSame('03:30', $next[PurgeAvailability::class]->format('H:i'));
    }

    /**
     * @return array<class-string, DateTimeImmutable> the next moment of each message, from now
     */
    private function next(bool $feeds): array
    {
        $next = [];

        foreach (new AvailabilitySchedule($feeds)->getSchedule()->getRecurringMessages() as $message) {
            $now = new DateTimeImmutable('+1 day UTC');
            $moment = $message->getTrigger()->getNextRunDate($now);
            self::assertInstanceOf(DateTimeImmutable::class, $moment);
            $context = new MessageContext('phil_availability', $message->getId(), $message->getTrigger(), $moment);

            foreach ($message->getMessages($context) as $sent) {
                $next[$sent::class] = $moment;
            }
        }

        return $next;
    }
}
