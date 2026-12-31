<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\Handler;

use DateTimeImmutable;
use LogicException;
use Override;
use Phil\PrivacyBundle\Application\AccountDeletion\AccountDeletions;
use Phil\PrivacyBundle\Application\AccountDeletion\DeletionWorkflow;
use Phil\PrivacyBundle\Application\Exception\AccountDeletionSweepFailed;
use Phil\PrivacyBundle\Application\Handler\AdvanceAccountDeletionHandler;
use Phil\PrivacyBundle\Application\Handler\ProcessDueAccountDeletionsHandler;
use Phil\PrivacyBundle\Application\Handler\RunRetentionHandler;
use Phil\PrivacyBundle\Application\Message\AdvanceAccountDeletion;
use Phil\PrivacyBundle\Application\Message\ProcessDueAccountDeletions;
use Phil\PrivacyBundle\Application\Message\RunRetention;
use Phil\PrivacyBundle\Application\RetentionJob;
use Phil\PrivacyBundle\Application\RetentionRun;
use Phil\PrivacyBundle\Application\SubjectErasure;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\AccountDeletion\DeletionPlace;
use Phil\PrivacyBundle\Domain\Retention\AccessResponse;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Retention\Mechanism;
use Phil\PrivacyBundle\Domain\Retention\RetentionPeriod;
use Phil\PrivacyBundle\Domain\Retention\RetentionRule;
use Phil\PrivacyBundle\Domain\Retention\RetentionSchedule;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\BrokenSubjectExporter;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\CountingReset;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\FixedScheduleSource;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\MemoryAccountDeletions;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\MemoryExportArchive;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\RecordingPurger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

#[CoversClass(AdvanceAccountDeletionHandler::class)]
#[CoversClass(ProcessDueAccountDeletionsHandler::class)]
#[CoversClass(AccountDeletionSweepFailed::class)]
#[CoversClass(RunRetentionHandler::class)]
#[CoversClass(AdvanceAccountDeletion::class)]
#[CoversClass(ProcessDueAccountDeletions::class)]
#[CoversClass(RunRetention::class)]
final class HandlersTest extends TestCase
{
    public function testTheSweepSendsOneMessagePerDueRequestAndRemovesExpiredExports(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $archive = new MemoryExportArchive();
        $archive->put('old', 'x', new DateTimeImmutable('2025-01-01T00:00:00Z'));

        $deletions = $this->deletions(new MemoryAccountDeletions(), $archive, $clock);
        $request = $deletions->request(DataSubject::fromString('m1'));
        $clock->modify('+30 days');

        $bus = new class implements MessageBusInterface {
            /** @var list<object> */
            public array $sent = [];

            #[Override]
            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->sent[] = $message;

                return new Envelope($message);
            }
        };

        new ProcessDueAccountDeletionsHandler($deletions, $bus)();

        self::assertCount(1, $bus->sent);
        self::assertInstanceOf(AdvanceAccountDeletion::class, $bus->sent[0]);
        self::assertSame($request->id, $bus->sent[0]->deletionId);
        self::assertSame([], $archive->files);
    }

    public function testAMessageThatFailsDoesNotHoldTheOnesAfterIt(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $store = new MemoryAccountDeletions();
        $deletions = new AccountDeletions($store, DeletionWorkflow::create(), new LockFactory(new InMemoryStore()), new SubjectExport([new BrokenSubjectExporter()]), new SubjectErasure([]), new MemoryExportArchive(), $clock, 'P30D', 'P7D');

        for ($i = 0; $i < ProcessDueAccountDeletionsHandler::BATCH; ++$i) {
            $deletions->request(DataSubject::fromString('broken-'.$i));
        }

        $sound = $deletions->request(DataSubject::fromString('m1'));
        $clock->modify('+30 days');
        $bus = new MessageBus([new HandleMessageMiddleware(new HandlersLocator([AdvanceAccountDeletion::class => [new AdvanceAccountDeletionHandler($deletions)]]))]);
        $reset = new CountingReset();

        try {
            new ProcessDueAccountDeletionsHandler($deletions, $bus, $reset)();
            self::fail('A sweep with failures ends in failure.');
        } catch (AccountDeletionSweepFailed $accountDeletionSweepFailed) {
            self::assertCount(ProcessDueAccountDeletionsHandler::BATCH, $accountDeletionSweepFailed->failures);
            self::assertSame(['RuntimeException'], array_values(array_unique($accountDeletionSweepFailed->failures)));
            self::assertStringStartsWith('100 account deletion(s) failed: '.array_key_first($accountDeletionSweepFailed->failures).' with RuntimeException, ', $accountDeletionSweepFailed->getMessage());
            self::assertStringEndsWith(' with RuntimeException; the next sweep comes back to them.', $accountDeletionSweepFailed->getMessage());
            self::assertStringNotContainsString('broken', $accountDeletionSweepFailed->getMessage());
            self::assertNull($accountDeletionSweepFailed->getPrevious());
        }

        self::assertSame(DeletionPlace::Erased, $store->rows[$sound->id]->getPlace());
        self::assertSame(ProcessDueAccountDeletionsHandler::BATCH, $reset->calls);
    }

    public function testASweepWithoutServicesToResetNamesItsFailures(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $archive = new MemoryExportArchive();
        $archive->purgeFails = true;

        $deletions = $this->deletions(new MemoryAccountDeletions(), $archive, $clock);
        $due = $deletions->request(DataSubject::fromString('m1'));
        $clock->modify('+30 days');
        $bus = self::createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new LogicException());

        try {
            new ProcessDueAccountDeletionsHandler($deletions, $bus)();
            self::fail('A sweep with failures ends in failure.');
        } catch (AccountDeletionSweepFailed $accountDeletionSweepFailed) {
            self::assertSame([[$due->id => 'LogicException'], 'UnexpectedValueException'], [$accountDeletionSweepFailed->failures, $accountDeletionSweepFailed->purge]);
        }
    }

    public function testATransportThatIsDownStopsTheSweep(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $archive = new MemoryExportArchive();
        $archive->files['old'] = ['zip', $clock->now()];
        $deletions = $this->deletions(new MemoryAccountDeletions(), $archive, $clock);
        $deletions->request(DataSubject::fromString('m1'));
        $deletions->request(DataSubject::fromString('m2'));

        $clock->modify('+30 days');

        $bus = self::createMock(MessageBusInterface::class);
        $bus->expects($this->once())->method('dispatch')->willThrowException(new TransportException('The broker is down.'));

        try {
            new ProcessDueAccountDeletionsHandler($deletions, $bus)();
            self::fail('A broker that is down is reported.');
        } catch (TransportException $transportException) {
            self::assertSame('The broker is down.', $transportException->getMessage());
        }

        self::assertSame([], $archive->files, 'The expired exports are deleted all the same.');
    }

    public function testAPurgeOfTheExportsThatFailsDoesNotHoldTheSweep(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $archive = new MemoryExportArchive();
        $archive->purgeFails = true;

        $deletions = $this->deletions(new MemoryAccountDeletions(), $archive, $clock);
        $due = $deletions->request(DataSubject::fromString('m1'));
        $clock->modify('+30 days');
        $bus = self::createMock(MessageBusInterface::class);
        $bus->expects($this->once())->method('dispatch')->with(new AdvanceAccountDeletion($due->id))->willReturn(new Envelope(new stdClass()));
        $reset = new CountingReset();

        try {
            new ProcessDueAccountDeletionsHandler($deletions, $bus, $reset)();
            self::fail('A sweep with failures ends in failure.');
        } catch (AccountDeletionSweepFailed $accountDeletionSweepFailed) {
            self::assertSame([[], 'UnexpectedValueException'], [$accountDeletionSweepFailed->failures, $accountDeletionSweepFailed->purge]);
            self::assertSame('0 account deletion(s) failed: the purge of the expired exports with UnexpectedValueException; the next sweep comes back to them.', $accountDeletionSweepFailed->getMessage());
        }

        self::assertSame(1, $reset->calls);
    }

    public function testAMessageCarriesAnIdentifierAndNothingElse(): void
    {
        self::assertSame(['deletionId'], array_keys(get_object_vars(new AdvanceAccountDeletion('x'))));
        self::assertSame([], get_object_vars(new ProcessDueAccountDeletions()));
        self::assertSame([], get_object_vars(new RunRetention()));
    }

    public function testAMessageAdvancesItsRequest(): void
    {
        $clock = new MockClock('2026-01-01T00:00:00Z');
        $store = new MemoryAccountDeletions();
        $deletions = $this->deletions($store, new MemoryExportArchive(), $clock);
        $request = $deletions->request(DataSubject::fromString('m1'));
        $clock->modify('+30 days');

        new AdvanceAccountDeletionHandler($deletions)(new AdvanceAccountDeletion($request->id));

        self::assertSame(DeletionPlace::Erased, $store->rows[$request->id]->getPlace());
    }

    public function testTheRetentionMessageRunsTheJob(): void
    {
        $purger = new RecordingPurger('trash');
        $run = new RetentionRun(new FixedScheduleSource(new RetentionSchedule([new RetentionRule('R-1', 'trash', [], RetentionPeriod::fixed('P30D'), Mechanism::Job, ErasureEffect::Deleted, AccessResponse::Returned)])), [$purger]);

        new RunRetentionHandler(new RetentionJob($run, new LockFactory(new InMemoryStore()), new MockClock()))();

        self::assertCount(1, $purger->orders);
    }

    private function deletions(MemoryAccountDeletions $store, MemoryExportArchive $archive, MockClock $clock): AccountDeletions
    {
        return new AccountDeletions($store, DeletionWorkflow::create(), new LockFactory(new InMemoryStore()), new SubjectExport([]), new SubjectErasure([]), $archive, $clock, 'P30D', 'P7D');
    }
}
