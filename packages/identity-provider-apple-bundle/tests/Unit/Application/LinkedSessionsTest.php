<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Tests\Unit\Application;

use Phil\IdentityProviderAppleBundle\Application\LinkedSessions;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\FakeApple;
use Phil\IdentityProviderAppleBundle\Tests\Fixture\NotificationHarness;
use Phil\IdentityProviderBundle\Application\Journal;
use Phil\IdentityProviderBundle\Application\Sessions;
use Phil\IdentityProviderBundle\Domain\Model\External\LinkedIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Audit\NullAuditRecorder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkedSessions::class)]
final class LinkedSessionsTest extends TestCase
{
    public function testTheAccountOfASubjectAndItsSessionsClosed(): void
    {
        $harness = new NotificationHarness();
        $harness->identities->save(LinkedIdentity::link($harness->account->id(), 'google', 'google-subject', $harness->clock->now()));

        $linked = new LinkedSessions($harness->identities, $harness->accounts, new Sessions($harness->sessions, new Journal(new NullAuditRecorder()), $harness->clock));

        self::assertSame($harness->account->id(), $linked->accountOf(FakeApple::SUBJECT));
        self::assertNull($linked->accountOf('another'));
        self::assertNull($linked->accountOf('google-subject'));
        self::assertSame(2, $linked->close($harness->account->id()));
        self::assertSame([], $harness->openSessions());
        self::assertSame(0, $linked->close('01JDUNKNOWN000000000000000'));
    }

    public function testWithoutTheSessionsModuleNothingIsClosed(): void
    {
        $harness = new NotificationHarness();
        $linked = new LinkedSessions($harness->identities, $harness->accounts);

        self::assertSame(0, $linked->close($harness->account->id()));
        self::assertCount(2, $harness->openSessions());
    }

    public function testTheLinkIsRemovedAndTheAccountKept(): void
    {
        $harness = new NotificationHarness();
        $harness->identities->save(LinkedIdentity::link($harness->account->id(), 'google', FakeApple::SUBJECT, $harness->clock->now()));

        $linked = new LinkedSessions($harness->identities, $harness->accounts);

        self::assertTrue($linked->unlink(FakeApple::SUBJECT));
        self::assertNull($harness->identities->find('apple', FakeApple::SUBJECT));
        self::assertNotNull($harness->identities->find('google', FakeApple::SUBJECT));
        self::assertNotNull($harness->accounts->get($harness->account->id()));
        self::assertFalse($linked->unlink(FakeApple::SUBJECT));
    }
}
