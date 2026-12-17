<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SweepCommand::class)]
final class SweepCommandTest extends TestCase
{
    public function testTheMembersWhoReachedTheAgeOfConsentAreToldUpToTheLimit(): void
    {
        $consents = new Consents()->registered();
        $consents->consent->register(new MemberId('member-2'), CalendarDate::fromString('2014-03-09'));
        $consents->clock->modify('2028-03-10 12:00:00');

        $tester = new CommandTester(new Command(null, new SweepCommand($consents->consent)));

        self::assertSame(Command::SUCCESS, $tester->execute(['--limit' => '1']));
        self::assertStringContainsString('0 unanswered requests erased, 1 members told of the handover.', $tester->getDisplay());
        self::assertSame(['member-2'], $consents->notifier->handovers);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['member-2', Consents::MEMBER], $consents->notifier->handovers);
        self::assertSame(SweepCommand::NAME, 'phil:guardian-consent:sweep');
        self::assertSame(100, new Command(null, new SweepCommand($consents->consent))->getDefinition()->getOption('limit')->getDefault());
    }
}
