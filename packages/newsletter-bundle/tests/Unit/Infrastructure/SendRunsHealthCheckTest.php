<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Infrastructure;

use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\NewsletterBundle\Domain\Enum\PauseReason;
use Phil\NewsletterBundle\Domain\Model\Campaign;
use Phil\NewsletterBundle\Domain\Model\SendRun;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Monitoring\SendRunsHealthCheck;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A run paused automatically holds its messages: the queue is empty, and looks well.
 */
#[CoversClass(SendRunsHealthCheck::class)]
final class SendRunsHealthCheckTest extends TestCase
{
    public function testARunPausedAutomaticallyIsDegradedUntilAnOperatorDecides(): void
    {
        $newsletter = new Newsletter();
        $check = new SendRunsHealthCheck($newsletter->runs);
        self::assertSame('newsletter', $check->name());
        self::assertEquals(CheckOutcome::up(), $check->check());

        $runs = $newsletter->sendRuns();
        $first = $runs->start(new Campaign('c1', Site::default(), $newsletter->list()->id, 'Hello', 'Hi'));
        $runs->pause($first->id);
        self::assertEquals(CheckOutcome::up(), $check->check(), 'Whoever paused it knows.');

        $paused = new SendRun('r2', 'c2', 1, $newsletter->clock->now());
        $paused->pause(PauseReason::Bounces, $newsletter->clock->now());

        $newsletter->runs->create($paused);
        self::assertEquals(CheckOutcome::degraded('Send runs paused automatically: 1.'), $check->check());

        $runs->cancel('r2');
        self::assertEquals(CheckOutcome::up(), $check->check());
    }
}
