<?php

declare(strict_types=1);

namespace Phil\VerificationMarksBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\VerificationMarksBundle\Application\Message\RecheckMarks;
use Phil\VerificationMarksBundle\Application\RecheckReport;
use Phil\VerificationMarksBundle\Infrastructure\Console\RecheckCommand;
use Phil\VerificationMarksBundle\Infrastructure\Messenger\RecheckMarksHandler;
use Phil\VerificationMarksBundle\Infrastructure\Scheduler\VerificationMarksSchedule;
use Phil\VerificationMarksBundle\Tests\Unit\Fixture\Site;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

#[CoversClass(VerificationMarksSchedule::class)]
#[CoversClass(RecheckMarks::class)]
#[CoversClass(RecheckMarksHandler::class)]
#[CoversClass(RecheckCommand::class)]
final class RecheckTest extends TestCase
{
    private const string SITE = 'https://site.example.net/';

    public function testTheRechecksRunEveryPeriodFromTheUtcTime(): void
    {
        $messages = new VerificationMarksSchedule('6 hours', '01:30')->getSchedule()->getRecurringMessages();

        self::assertCount(1, $messages);
        $message = $messages[0];
        self::assertSame('every 6 hours', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 01:30:00', '2027-01-01 07:30:00'], $this->runs($message, '2027-01-01 00:00:00'));
        self::assertEquals([new RecheckMarks()], iterator_to_array($message->getMessages(new MessageContext('phil_verification_marks', $message->getId(), $message->getTrigger(), new DateTimeImmutable('2027-01-01 01:30:00 UTC'))), false));
    }

    public function testTheDefaultIsEveryHourFromThreeUtc(): void
    {
        $message = new VerificationMarksSchedule()->getSchedule()->getRecurringMessages()[0];

        self::assertSame('every 1 hour', (string) $message->getTrigger());
        self::assertSame(['2027-01-01 03:00:00', '2027-01-01 04:00:00'], $this->runs($message, '2027-01-01 02:30:00'));
        self::assertSame('phil_verification_marks', VerificationMarksSchedule::NAME);
    }

    public function testTheHandlerChecksOneBatch(): void
    {
        $site = $this->site();
        $site->clock->modify('+31 days');

        self::assertEquals(new RecheckReport(1, 1), new RecheckMarksHandler($site->checks)());
        self::assertEquals(new RecheckReport(), new RecheckMarksHandler($site->checks)());
    }

    public function testTheCommandChecksThemAndSaysHowMany(): void
    {
        $site = $this->site();
        $tester = new CommandTester(new Command(RecheckCommand::NAME, new RecheckCommand($site->checks)));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('0 marks checked: 0 confirmed, 0 revoked, 0 unreachable; 0 expired domain challenges removed.', $this->display($tester));

        $site->clock->modify('+31 days');
        $site->web->down('https://example.org/.well-known/verification-mark.txt');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('2 marks checked: 1 confirmed, 0 revoked, 1 unreachable; 0 expired domain challenges removed.', $this->display($tester));
        self::assertSame('phil:verification-marks:recheck', RecheckCommand::NAME);
    }

    /**
     * The output on one line: the console wraps it at the terminal's width.
     */
    private function display(CommandTester $tester): string
    {
        return preg_replace('/\s+/', ' ', $tester->getDisplay()) ?? '';
    }

    /**
     * A site whose link stays, and a domain whose record is gone.
     */
    private function site(): Site
    {
        $site = new Site();
        $site->web->answer(self::SITE, Site::linkingBack('ada'));
        $site->checks->confirmLink(Site::member('ada'), Site::PROFILE.'ada', self::SITE);

        $challenge = $site->marks->startDomainProof(Site::member('ada'), 'example.org');
        $site->dns->set('_verification-mark.example.org', [$challenge->proof->value()]);
        $site->checks->confirmDomain(Site::member('ada'), 'example.org');
        $site->dns->set('_verification-mark.example.org', []);

        return $site;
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
