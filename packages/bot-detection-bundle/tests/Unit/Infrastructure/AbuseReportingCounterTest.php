<?php

declare(strict_types=1);

namespace Phil\BotDetectionBundle\Tests\Unit\Infrastructure;

use Phil\BotDetectionBundle\Application\VerdictHandler;
use Phil\BotDetectionBundle\Domain\Friction\FrictionPolicy;
use Phil\BotDetectionBundle\Domain\Verdict\Verdict;
use Phil\BotDetectionBundle\Infrastructure\Abuse\AbuseReportingCounter;
use Phil\BotDetectionBundle\Tests\Unit\Application\Fixture\InMemoryRobotVerdictCounter;
use Phil\RateLimitBundle\Application\AbuseReporter;
use Phil\RateLimitBundle\Application\Event\AbuseDetected;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(AbuseReportingCounter::class)]
final class AbuseReportingCounterTest extends TestCase
{
    /**
     * Only a robot verdict is counted and reported, and as its kind alone: the counter has no request to take an
     * address or a route from.
     */
    public function testEachRobotVerdictIsCountedAndReportedAsItsKindAlone(): void
    {
        $events = new EventDispatcher();
        $reported = [];
        $events->addListener(AbuseDetected::class, static function (AbuseDetected $abuse) use (&$reported): void {
            $reported[] = $abuse;
        });
        $counter = new InMemoryRobotVerdictCounter();
        $handler = new VerdictHandler(FrictionPolicy::robotOrUnknown(), new AbuseReportingCounter($counter, new AbuseReporter(events: $events)));

        $handler->handle(Verdict::Human);
        $handler->handle(Verdict::Unknown);
        $handler->handle(Verdict::Robot);
        $handler->handle(Verdict::Robot);

        self::assertSame(2, $counter->count);
        self::assertEquals([new AbuseDetected('bot_detection.robot_verdict'), new AbuseDetected('bot_detection.robot_verdict')], $reported);
    }
}
