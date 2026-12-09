<?php

declare(strict_types=1);

namespace Phil\BotDetectionBundle\Infrastructure\Abuse;

use Override;
use Phil\BotDetectionBundle\Domain\Counter\RobotVerdictCounter;
use Phil\RateLimitBundle\Application\AbuseReporter;

/**
 * A counter that also reports each robot verdict to the common channel of abuse of `phil/rate-limit-bundle`, as
 * `bot_detection.robot_verdict`, its kind alone: like the counter, it has no request, so no address and no route reach
 * the channel, whose log keeps one line per window.
 */
final readonly class AbuseReportingCounter implements RobotVerdictCounter
{
    public const string KIND = 'bot_detection.robot_verdict';

    public function __construct(
        private RobotVerdictCounter $counter,
        private AbuseReporter $abuse,
    ) {
    }

    #[Override]
    public function increment(): void
    {
        $this->counter->increment();
        $this->abuse->report(self::KIND);
    }
}
