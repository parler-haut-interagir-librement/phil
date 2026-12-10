<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\ReportingBundle\Application\Contract\ExportStore;
use Phil\ReportingBundle\Application\Exception\ExportFailed;
use Phil\ReportingBundle\Application\Message\RunReport;
use Phil\ReportingBundle\Application\Message\RunScheduledReport;
use Phil\ReportingBundle\Application\Report\ReportJob;
use Phil\ReportingBundle\Application\Report\ReportRunner;
use Phil\ReportingBundle\Application\Report\ReportStream;
use Phil\ReportingBundle\Application\Report\Schedules;
use Phil\ReportingBundle\Application\Report\StoredExport;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryExportStore;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryJobStore;
use Phil\ReportingBundle\Infrastructure\Memory\InMemoryScheduledRunLog;
use Phil\ReportingBundle\Infrastructure\Messenger\ReportQueue;
use Phil\ReportingBundle\Infrastructure\Messenger\RunReportHandler;
use Phil\ReportingBundle\Infrastructure\Messenger\RunScheduledReportHandler;
use Phil\ReportingBundle\Infrastructure\Scheduler\ReportScheduleProvider;
use Phil\ReportingBundle\Infrastructure\Scheduler\ScheduledReportRuns;
use Phil\ReportingBundle\Tests\Unit\Fixture\RecordingDelivery;
use Phil\ReportingBundle\Tests\Unit\Fixture\Reporting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\PeriodicalTrigger;

#[CoversClass(ReportQueue::class)]
#[CoversClass(RunReportHandler::class)]
#[CoversClass(RunScheduledReportHandler::class)]
#[CoversClass(ReportScheduleProvider::class)]
#[CoversClass(ScheduledReportRuns::class)]
final class MessengerTest extends TestCase
{
    public function testAQueuedReportCarriesItsIdentifierOnly(): void
    {
        $jobs = new InMemoryJobStore();
        $bus = $this->bus();
        $job = new ReportJob('sales', 'csv', Reporting::request(), 'mail', ['ada@example.com']);

        $id = new ReportQueue($jobs, $bus)->queue($job);

        self::assertEquals([new RunReport($id)], $bus->messages);
        self::assertSame($job, $jobs->find($id));
    }

    public function testTheHandlerRunsTheJob(): void
    {
        $jobs = new InMemoryJobStore();
        $exports = new InMemoryExportStore();
        $handler = new RunReportHandler(new ReportRunner(Reporting::reports(), $jobs, $exports, new ServiceLocator([])), $jobs);

        $handler(new RunReport($jobs->keep(new ReportJob('sales', 'csv', Reporting::request()))));

        self::assertSame([], $jobs->ids());
        self::assertCount(1, $exports->contents());
    }

    public function testAFailureOfTheBundleIsNeverRetried(): void
    {
        $jobs = new InMemoryJobStore();
        $handler = new RunReportHandler(new ReportRunner(Reporting::reports(), $jobs, new InMemoryExportStore(), new ServiceLocator([])), $jobs);
        $id = $jobs->keep(new ReportJob('nope', 'csv', Reporting::request(), null, ['ada@example.com']));

        try {
            $handler(new RunReport($id));
            self::fail('Handled.');
        } catch (UnrecoverableMessageHandlingException $unrecoverableMessageHandlingException) {
            self::assertSame('There is no report "nope".', $unrecoverableMessageHandlingException->getMessage());
            self::assertSame('There is no report "nope".', $unrecoverableMessageHandlingException->getPrevious()?->getMessage());
        }

        self::assertSame([], $jobs->ids());
    }

    public function testAnotherFailureIsLeftForARetry(): void
    {
        $jobs = new InMemoryJobStore();
        $handler = new RunReportHandler(new ReportRunner(Reporting::reports(), $jobs, new InMemoryExportStore(), new ServiceLocator(['record' => static fn (): RecordingDelivery => new RecordingDelivery(fails: true)])), $jobs);
        $id = $jobs->keep(new ReportJob('sales', 'csv', Reporting::request(), 'record'));

        try {
            $handler(new RunReport($id));
            self::fail('Handled.');
        } catch (RuntimeException $runtimeException) {
            self::assertNotInstanceOf(UnrecoverableMessageHandlingException::class, $runtimeException);
        }

        self::assertSame([$id], $jobs->ids());
    }

    public function testATransportPastItsRateLimitHasMessengerRunTheJobAgainWithTheLimitersDelay(): void
    {
        foreach (['+1 hour' => [3_598_000, 3_600_000], '-1 minute' => [0, 0]] as $retryAfter => [$least, $most]) {
            $jobs = new InMemoryJobStore();
            $exports = new InMemoryExportStore();
            $handler = new RunReportHandler(new ReportRunner(Reporting::reports(), $jobs, $exports, new ServiceLocator(['record' => static fn (): RecordingDelivery => new RecordingDelivery(limitedUntil: new DateTimeImmutable($retryAfter))])), $jobs);
            $id = $jobs->keep(new ReportJob('sales', 'csv', Reporting::request(), 'record'));

            try {
                $handler(new RunReport($id));
                self::fail('Handled.');
            } catch (RecoverableMessageHandlingException $recoverable) {
                self::assertGreaterThanOrEqual($least, $recoverable->getRetryDelay());
                self::assertLessThanOrEqual($most, $recoverable->getRetryDelay());
                self::assertInstanceOf(RateLimitExceededException::class, $recoverable->getPrevious());
                self::assertSame(0, $recoverable->getCode());
                self::assertSame('The rate limit of the mail transport is exceeded.', $recoverable->getMessage());
            }

            self::assertSame([$id], $jobs->ids(), 'The job stays for the retry.');
        }
    }

    public function testAnExportThatCannotBeWrittenIsLeftForARetry(): void
    {
        $jobs = new InMemoryJobStore();
        $full = new class implements ExportStore {
            #[Override]
            public function keep(ReportStream $content, string $filename, string $mediaType, int $rows): StoredExport
            {
                throw ExportFailed::because('the disk is full');
            }

            #[Override]
            public function open(string $id): ReportStream
            {
                return ReportStream::temporary();
            }

            #[Override]
            public function remove(string $id): void
            {
            }
        };
        $handler = new RunReportHandler(new ReportRunner(Reporting::reports(), $jobs, $full, new ServiceLocator([])), $jobs);
        $id = $jobs->keep(new ReportJob('sales', 'csv', Reporting::request()));

        try {
            $handler(new RunReport($id));
            self::fail('Handled.');
        } catch (ExportFailed $exportFailed) {
            self::assertSame('The export failed: the disk is full.', $exportFailed->getMessage());
        }

        self::assertSame([$id], $jobs->ids());
    }

    public function testADueScheduleIsQueued(): void
    {
        $jobs = new InMemoryJobStore();
        $bus = $this->bus();
        $schedules = Schedules::fromConfig(['monthly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 month', 'from' => null, 'period' => 'last_month', 'delivery' => 'mail', 'recipients' => ['ada@example.com'], 'parameters' => []]], Reporting::periods());

        new RunScheduledReportHandler($schedules, new ReportQueue($jobs, $bus))(new RunScheduledReport('monthly'));

        self::assertCount(1, $jobs->ids());
        self::assertEquals([new RunReport($jobs->ids()[0])], $bus->messages);
        self::assertEquals($schedules->job('monthly'), $jobs->find($jobs->ids()[0]));
    }

    public function testAPeriodAlreadyQueuedIsNotQueuedAgain(): void
    {
        $jobs = new InMemoryJobStore();
        $bus = $this->bus();
        $runs = new InMemoryScheduledRunLog();
        $schedules = Schedules::fromConfig(['monthly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 month', 'from' => null, 'period' => 'last_month', 'delivery' => 'mail', 'recipients' => ['ada@example.com'], 'parameters' => []]], Reporting::periods());
        $handler = new RunScheduledReportHandler($schedules, new ReportQueue($jobs, $bus), $runs);

        $handler(new RunScheduledReport('monthly'));
        $handler(new RunScheduledReport('monthly'));

        self::assertCount(1, $jobs->ids());
        self::assertCount(1, $bus->messages);
        self::assertFalse($runs->claim('monthly', $schedules->job('monthly')->request->period));
    }

    public function testEachRunOfAScheduleMoreFrequentThanItsPeriodIsQueuedOnce(): void
    {
        $jobs = new InMemoryJobStore();
        $bus = $this->bus();
        $schedules = Schedules::fromConfig(['hourly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 hour', 'from' => null, 'period' => 'today', 'delivery' => null, 'recipients' => [], 'parameters' => []]], Reporting::periods());
        $handler = new RunScheduledReportHandler($schedules, new ReportQueue($jobs, $bus), new InMemoryScheduledRunLog());

        $handler(new RunScheduledReport('hourly', new DateTimeImmutable('2026-03-10 10:00 UTC')));
        $handler(new RunScheduledReport('hourly', new DateTimeImmutable('2026-03-10 10:00 UTC')));
        $handler(new RunScheduledReport('hourly', new DateTimeImmutable('2026-03-10 11:00 UTC')));

        self::assertCount(2, $jobs->ids());
        self::assertCount(2, $bus->messages);
    }

    public function testAJobThatCannotBeQueuedReleasesItsPeriod(): void
    {
        $runs = new InMemoryScheduledRunLog();
        $schedules = Schedules::fromConfig(['monthly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 month', 'from' => null, 'period' => 'last_month', 'delivery' => 'mail', 'recipients' => ['ada@example.com'], 'parameters' => []]], Reporting::periods());
        $failure = new RuntimeException('The transport is out of reach.');
        $bus = new readonly class($failure) implements MessageBusInterface {
            public function __construct(private RuntimeException $failure)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                throw $this->failure;
            }
        };

        try {
            new RunScheduledReportHandler($schedules, new ReportQueue(new InMemoryJobStore(), $bus), $runs)(new RunScheduledReport('monthly', new DateTimeImmutable('2026-03-01 06:00 UTC')));
            self::fail('Queued.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }

        self::assertTrue($runs->claim('monthly', $schedules->job('monthly')->request->period, new DateTimeImmutable('2026-03-01 06:00 UTC')));

        try {
            new RunScheduledReportHandler($schedules, new ReportQueue(new InMemoryJobStore(), $bus))(new RunScheduledReport('monthly'));
            self::fail('Queued without a run log.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame($failure, $runtimeException);
        }
    }

    public function testTheSchedule(): void
    {
        $schedules = Schedules::fromConfig([
            'monthly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 month', 'from' => '2026-11-01 06:00:00', 'period' => 'last_month', 'delivery' => null, 'recipients' => [], 'parameters' => []],
            'daily' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 day', 'from' => null, 'period' => 'yesterday', 'delivery' => null, 'recipients' => [], 'parameters' => []],
        ], Reporting::periods());

        $messages = new ReportScheduleProvider($schedules)->getSchedule()->getRecurringMessages();

        self::assertSame('phil_reporting', ReportScheduleProvider::NAME);
        self::assertCount(2, $messages);
        self::assertInstanceOf(PeriodicalTrigger::class, $messages[0]->getTrigger());
        $due = new DateTimeImmutable('2026-12-01 06:00:00');
        self::assertEquals([new RunScheduledReport('monthly', $due)], iterator_to_array($messages[0]->getProvider()->getMessages(new MessageContext('s', 'i', $messages[0]->getTrigger(), $due))));
        self::assertSame(['monthly', 'daily'], [$messages[0]->getProvider()->getId(), $messages[1]->getProvider()->getId()]);
        self::assertSame('2026-11-01 06:00:00', $messages[0]->getTrigger()->getNextRunDate(new DateTimeImmutable('2026-10-15 00:00:00'))?->format('Y-m-d H:i:s'));
        self::assertSame(['every 1 month', 'every 1 day'], [(string) $messages[0]->getTrigger(), (string) $messages[1]->getTrigger()]);
        self::assertSame([], new ReportScheduleProvider(Schedules::fromConfig([], Reporting::periods()))->getSchedule()->getRecurringMessages());
    }

    public function testAMonthlyReportFallsOnTheSameDayOfEveryMonth(): void
    {
        $schedules = Schedules::fromConfig([
            'monthly' => ['report' => 'sales', 'format' => 'csv', 'every' => '1 month', 'from' => '2026-11-01 06:00:00', 'period' => 'last_month', 'delivery' => null, 'recipients' => [], 'parameters' => []],
        ], Reporting::periods());
        $trigger = new ReportScheduleProvider($schedules)->getSchedule()->getRecurringMessages()[0]->getTrigger();

        $runs = [];
        $run = new DateTimeImmutable('2026-11-01 06:00:00');

        for ($i = 0; $i < 6; ++$i) {
            $run = $trigger->getNextRunDate($run);
            self::assertInstanceOf(DateTimeImmutable::class, $run);
            $runs[] = $run->format('Y-m-d H:i');
        }

        // A month is a month of the calendar, not 30 days: February is crossed without a shift.
        self::assertSame(['2026-12-01 06:00', '2027-01-01 06:00', '2027-02-01 06:00', '2027-03-01 06:00', '2027-04-01 06:00', '2027-05-01 06:00'], $runs);
    }

    /**
     * @return MessageBusInterface&object{messages: list<object>}
     */
    private function bus(): MessageBusInterface
    {
        return new class implements MessageBusInterface {
            /** @var list<object> */
            public array $messages = [];

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->messages[] = $message;

                return new Envelope($message, $stamps);
            }
        };
    }
}
