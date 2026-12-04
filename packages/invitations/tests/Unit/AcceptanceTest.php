<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use DateTimeImmutable;
use Phil\Invitations\Acceptance;
use Phil\Invitations\Exception\InvalidInvitation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Acceptance::class)]
final class AcceptanceTest extends TestCase
{
    public function testAnAcceptanceKeepsWhoAcceptedAndWhen(): void
    {
        $at = new DateTimeImmutable('2026-12-02 10:00:00');
        $acceptance = new Acceptance('0123456789abcdef0123456789abcdef', 'member-2', $at);

        self::assertSame('0123456789abcdef0123456789abcdef', $acceptance->invitationId);
        self::assertSame('member-2', $acceptance->member);
        self::assertSame($at, $acceptance->acceptedAt);
    }

    public function testAnInvalidInvitationIdentifierIsRefused(): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('An invitation identifier is 32 lowercase hexadecimal digits.');

        new Acceptance('nope', 'member-2', new DateTimeImmutable('2026-12-02'));
    }

    public function testAnInvalidMemberIsRefused(): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier');

        new Acceptance('0123456789abcdef0123456789abcdef', 'ada@example.org', new DateTimeImmutable('2026-12-02'));
    }
}
