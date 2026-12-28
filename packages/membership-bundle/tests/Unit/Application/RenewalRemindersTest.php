<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Tests\Unit\Application;

use DateTimeZone;
use Phil\MembershipBundle\Application\Memberships;
use Phil\MembershipBundle\Application\RenewalReminders;
use Phil\MembershipBundle\Domain\Event\MembershipExpiring;
use Phil\MembershipBundle\Domain\Membership\Source;
use Phil\MembershipBundle\Tests\Unit\Support\InMemoryMemberships;
use Phil\MembershipBundle\Tests\Unit\Support\Levels;
use Phil\MembershipBundle\Tests\Unit\Support\RecordingDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;

#[CoversClass(RenewalReminders::class)]
#[CoversClass(MembershipExpiring::class)]
final class RenewalRemindersTest extends TestCase
{
    public function testEachMembershipEndingSoonIsRemindedOncePerEnd(): void
    {
        $repository = new InMemoryMemberships();
        $memberships = new Memberships($repository, Levels::catalog(), new DateTimeZone('America/Toronto'));
        $soon = $memberships->grant('ada', 'individual', Source::manual(), Levels::at('2025-07-01'));
        $memberships->grant('bob', 'individual', Source::manual(), Levels::at('2025-09-01'));
        $memberships->grant('cy', 'individual', Source::subscription('sub-1'), Levels::at('2025-07-01'));

        $dispatcher = new RecordingDispatcher();
        $reminders = new RenewalReminders($repository, $dispatcher, 30, 10);

        self::assertSame(1, $reminders->send(Levels::at('2026-06-10')));
        self::assertEquals([new MembershipExpiring($soon->id, 'ada', 'individual', Levels::at('2026-07-01'), Levels::at('2026-06-10'))], $dispatcher->events);
        self::assertSame(0, $reminders->send(Levels::at('2026-06-11')));

        $memberships->renew($soon->id, Levels::at('2026-06-20'));

        self::assertSame(1, $reminders->send(Levels::at('2027-06-05')));
        self::assertSame('ada', $dispatcher->events[1] instanceof MembershipExpiring ? $dispatcher->events[1]->member : null);
    }

    public function testAListenerThatFailsLeavesTheMemberToTheNextRun(): void
    {
        $repository = new InMemoryMemberships();
        new Memberships($repository, Levels::catalog(), new DateTimeZone('America/Toronto'))->grant('ada', 'individual', Source::manual(), Levels::at('2025-07-01'));
        $failing = new class implements EventDispatcherInterface {
            public function dispatch(object $event): object
            {
                throw new RuntimeException('The mailer is down.');
            }
        };

        try {
            new RenewalReminders($repository, $failing, 30, 10)->send(Levels::at('2026-06-10'));
            self::fail('The failure of the listener was hidden.');
        } catch (RuntimeException) {
            self::assertSame(1, new RenewalReminders($repository, new RecordingDispatcher(), 30, 10)->send(Levels::at('2026-06-11')));
        }
    }

    public function testTheWindowAndTheBatchBoundARun(): void
    {
        $repository = new InMemoryMemberships();
        $memberships = new Memberships($repository, Levels::catalog(), new DateTimeZone('America/Toronto'));
        $memberships->grant('ada', 'individual', Source::manual(), Levels::at('2025-07-01'));
        $memberships->grant('bob', 'individual', Source::manual(), Levels::at('2025-07-31'));
        $memberships->grant('cy', 'individual', Source::manual(), Levels::at('2025-08-01'));

        self::assertSame(1, new RenewalReminders($repository, new RecordingDispatcher(), 30, 10)->send(Levels::at('2026-07-01')));
        self::assertSame(1, new RenewalReminders($repository, new RecordingDispatcher(), 60, 1)->send(Levels::at('2026-07-02')));
        self::assertSame(1, new RenewalReminders($repository, new RecordingDispatcher(), 60, 1)->send(Levels::at('2026-07-02')));
    }
}
