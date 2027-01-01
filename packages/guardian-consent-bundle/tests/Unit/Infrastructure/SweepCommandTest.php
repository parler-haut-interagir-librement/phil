<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\ConsentStatus;
use Phil\GuardianConsent\Feature;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\NoticeVersion;
use Phil\GuardianConsentBundle\Infrastructure\Console\SweepCommand;
use Phil\GuardianConsentBundle\Tests\Unit\Support\Consents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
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
        self::assertStringContainsString('0 unanswered requests erased, 1 members told of the handover, 0 without an address.', $tester->getDisplay());
        self::assertSame(['member-2'], $consents->notifier->handovers);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame(['member-2', Consents::MEMBER], $consents->notifier->handovers);
        self::assertSame(SweepCommand::NAME, 'phil:guardian-consent:sweep');
        self::assertSame(100, new Command(null, new SweepCommand($consents->consent))->getDefinition()->getOption('limit')->getDefault());
    }

    public function testANoticeThatFailsIsNamedWithoutItsMessageAndFailsTheRun(): void
    {
        $consents = new Consents()->registered();

        foreach (['member-2', '3', 'member-4'] as $member) {
            $consents->consent->register(new MemberId($member), CalendarDate::fromString(Consents::BIRTH_DATE));
        }

        $consents->clock->modify('2028-03-10 12:00:00');
        $consents->notifier->onHandover = static fn (MemberId $member): bool => match ($member->value) {
            'member-2', '3' => throw new RuntimeException('Refused: ada@example.org.'),
            'member-4' => false,
            default => true,
        };

        $tester = new CommandTester(new Command(null, new SweepCommand($consents->consent)));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        $display = $tester->getDisplay();
        self::assertStringContainsString('0 unanswered requests erased, 1 members told of the handover, 1 without an address.', $display);
        self::assertStringContainsString('2 notices of the handover failed; the next run tries them again.', $display);
        self::assertStringContainsString('* 3: RuntimeException', $display);
        self::assertStringContainsString('* member-2: RuntimeException', $display);
        self::assertStringNotContainsString('[OK]', $display);
        self::assertStringNotContainsString('ada@example.org', $display);

        $consents->notifier->onHandover = null;
        $consents->clock->modify('+1 day');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('[OK] 0 unanswered requests erased, 3 members told of the handover, 0 without', $tester->getDisplay());
        self::assertSame([Consents::MEMBER, '3', 'member-2', 'member-4'], $consents->notifier->handovers);
    }

    public function testAMemberErasedOrHandedOverWhileTheOthersAreToldIsLeftAsTheyAre(): void
    {
        $consents = new Consents()->registered();
        [$erased, $handedOver] = [new MemberId('member-2'), new MemberId('member-3')];
        $consents->consent->register($erased, CalendarDate::fromString(Consents::BIRTH_DATE));
        $consents->consent->register($handedOver, CalendarDate::fromString(Consents::BIRTH_DATE));
        $consents->clock->modify('2028-03-10 12:00:00');
        $consents->notifier->onHandover = static function () use ($consents, $erased, $handedOver): bool {
            $consents->minors->remove($erased);
            $consents->consent->handOver($handedOver, [new Feature('messages')], new NoticeVersion('2028-01'));

            return true;
        };

        self::assertSame(1, $consents->consent->sweep()->handoverNotices);
        self::assertSame([Consents::MEMBER], $consents->notifier->handovers);
        self::assertNull($consents->minors->get($erased));
        self::assertSame(ConsentStatus::Granted, $consents->consent->status($handedOver, new Feature('messages')));
    }
}
