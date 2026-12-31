<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\MediaBundle\Application\MediaLibrary;
use Phil\MediaBundle\Application\MediaPurge;
use Phil\MediaBundle\Application\Message\PurgeMedia;
use Phil\MediaBundle\Application\PurgeReport;
use Phil\MediaBundle\Domain\Repository\DerivedFilesDeletionRepository;
use Phil\MediaBundle\Infrastructure\Console\PurgeCommand;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineDerivedFilesDeletionRepository;
use Phil\MediaBundle\Infrastructure\Doctrine\DoctrineMediaRepository;
use Phil\MediaBundle\Infrastructure\Image\GdImageProcessor;
use Phil\MediaBundle\Infrastructure\Messenger\PurgeMediaHandler;
use Phil\MediaBundle\Infrastructure\Scheduler\MediaSchedule;
use Phil\MediaBundle\Infrastructure\Storage\FilesystemStorage;
use Phil\MediaBundle\Tests\Unit\Fixtures\Database;
use Phil\MediaBundle\Tests\Unit\Fixtures\FailingDerivedFiles;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(MediaSchedule::class)]
#[CoversClass(PurgeMedia::class)]
#[CoversClass(PurgeMediaHandler::class)]
#[CoversClass(PurgeCommand::class)]
final class PurgeTest extends TestCase
{
    private const string ASKED = '2027-06-01 10:00:00 UTC';

    private const string SHOWN = '2027-06-01 10:00';

    public function testThePurgeRunsEveryPeriodFromTheUtcTime(): void
    {
        $messages = new MediaSchedule('6 hours', '01:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertSame('every 6 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 01:30:00', '2027-01-01 07:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new PurgeMedia()], iterator_to_array($message->getMessages(new MessageContext('phil_media', $message->getId(), $message->getTrigger(), new DateTimeImmutable('2027-01-01 01:30:00 UTC'))), false));
    }

    public function testTheDefaultIsOnceADayAtHalfPastThreeUtc(): void
    {
        $message = new MediaSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 day', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 03:30:00', '2027-01-02 03:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertSame('phil_media', MediaSchedule::NAME);
    }

    public function testTheHandlerAndTheCommandRunThePurge(): void
    {
        [$library, $purge, $clock, $storage] = $this->world(fail: 2);
        $media = $library->upload(Images::file(Images::png(4, 4)), 'a.png');
        $storage->write("formats/{$media->id}/1/original-public", 'x');
        $deleted = $library->upload(Images::file('x'), 'b.mp3');
        $library->delete($deleted);
        $clock->modify('+2 hours');

        self::assertEquals(new PurgeReport(0, 1, 1, 1, new DateTimeImmutable(self::ASKED)), new PurgeMediaHandler($purge)());

        $clock->modify('+2 hours');
        $tester = new CommandTester(new PurgeCommand($purge));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('[OK] 1 deleted media freed of their derived files, 0 failed; 0 stale public original(s) erased.', $this->shown($tester));
        self::assertSame('phil:media:purge', new PurgeCommand($purge)->getName());
    }

    public function testTheCommandCountsWhatItsLimitLeft(): void
    {
        [$library, $purge, $clock, , $deletions] = $this->world(fail: 2);

        foreach (['a', 'b'] as $name) {
            $library->delete($library->upload(Images::file('x'), $name.'.mp3'));
        }

        $clock->modify('+2 hours');
        $tester = new CommandTester(new PurgeCommand($purge));

        self::assertSame(Command::FAILURE, $tester->execute(['--limit' => '1']));
        self::assertStringContainsString('[WARNING] 1 deleted media freed of their derived files, 0 failed; 0 stale public original(s) erased. 1 deletion(s) still to do', $this->shown($tester));
        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $deletions->request('00000000-0000-7000-8000-000000000001', $clock->now()->modify('-10 minutes'));
        self::assertSame(Command::SUCCESS, $tester->execute([]), 'a deletion under way');
    }

    public function testTheCommandFailsWhileDeletionsAreLeftAndReadsItsLimit(): void
    {
        [$library, $purge, $clock] = $this->world(fail: 10);

        foreach (['a', 'b'] as $name) {
            $library->delete($library->upload(Images::file('x'), $name.'.mp3'));
        }

        $clock->modify('+2 hours');
        $tester = new CommandTester(new PurgeCommand($purge));

        self::assertSame(Command::FAILURE, $tester->execute(['--limit' => '1']));
        self::assertStringContainsString('[WARNING] 0 deleted media freed of their derived files, 1 failed; 0 stale public original(s) erased. 2 deletion(s) still to do, the oldest asked on '.self::SHOWN.' UTC.', $this->shown($tester));

        self::assertSame(Command::FAILURE, $tester->execute([]), 'the other one, tried in turn');
        self::assertSame(Command::FAILURE, $tester->execute([]), 'neither is an hour old again');
        self::assertStringContainsString('[WARNING] 0 deleted media freed of their derived files, 0 failed; 0 stale public original(s) erased. 2 deletion(s) still to do', $this->shown($tester));

        foreach (['0', '-1', 'x', '1.5', '01', '', "1\n"] as $limit) {
            self::assertSame(Command::INVALID, $tester->execute(['--limit' => $limit]), $limit);
            self::assertStringContainsString('The limit is a whole number of 1 or more.', $tester->getDisplay());
        }

        self::assertSame('500', new PurgeCommand($purge)->getDefinition()->getOption('limit')->getDefault());
    }

    /**
     * @return array{MediaLibrary, MediaPurge, MockClock, FilesystemStorage, DoctrineDerivedFilesDeletionRepository}
     */
    private function world(int $fail): array
    {
        $entityManager = Database::entityManager();
        $repository = new DoctrineMediaRepository($entityManager);
        $deletions = new DoctrineDerivedFilesDeletionRepository($entityManager);
        $storage = new FilesystemStorage(Images::directory());
        $clock = new MockClock(self::ASKED);
        $derived = new FailingDerivedFiles($fail, 'Not now.');

        return [
            new MediaLibrary($repository, $storage, new GdImageProcessor(), $clock, derivedFiles: [$derived], derivedDeletions: $deletions),
            new MediaPurge($repository, $storage, $deletions, $clock, [$derived]),
            $clock,
            $storage,
            $deletions,
        ];
    }

    public function testTheCommandFailsWhenTheOldestIsNotKnown(): void
    {
        $deletions = self::createStub(DerivedFilesDeletionRepository::class);
        $deletions->method('due')->willReturn([]);
        $deletions->method('left')->willReturn([1, null]);
        $tester = new CommandTester(new PurgeCommand(new MediaPurge(new DoctrineMediaRepository(Database::entityManager()), new FilesystemStorage(Images::directory()), $deletions, new MockClock(self::ASKED))));

        self::assertSame(Command::FAILURE, $tester->execute([]), 'done by another purge in between');
        self::assertStringContainsString('1 deletion(s) still to do, the oldest asked on ? UTC.', $this->shown($tester));
    }

    /**
     * What the command wrote, on one line.
     */
    private function shown(CommandTester $tester): string
    {
        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    /**
     * @return list<string>
     */
    private function runs(RecurringMessage $message, string $from): array
    {
        $utc = new DateTimeZone('UTC');
        $first = $message->getTrigger()->getNextRunDate(new DateTimeImmutable($from, $utc));
        self::assertNotNull($first);
        $second = $message->getTrigger()->getNextRunDate($first);
        self::assertNotNull($second);

        return [$first->setTimezone($utc)->format('Y-m-d H:i:s'), $second->setTimezone($utc)->format('Y-m-d H:i:s')];
    }
}
