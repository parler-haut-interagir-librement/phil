<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use LogicException;
use Phil\Invitations\IssuedInvitation;
use Phil\Invitations\Tests\Unit\Fixture\Invitations;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IssuedInvitation::class)]
final class IssuedInvitationTest extends TestCase
{
    public function testTheTokenNeverLeavesInADumpOrASerialization(): void
    {
        $issued = new IssuedInvitation(Invitations::make(), 'secret-token', Url::fromString('https://club.example/join?token=secret-token'));

        self::assertSame(['invitation' => '0123456789abcdef0123456789abcdef', 'token' => 'hidden', 'url' => 'hidden'], $issued->__debugInfo());
        self::assertStringNotContainsString('secret-token', print_r($issued, true));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('never serialized');

        serialize($issued);
    }
}
