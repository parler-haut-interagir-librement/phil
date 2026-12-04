<?php

declare(strict_types=1);

namespace Phil\Invitations\Tests\Unit;

use Phil\Invitations\Exception\InvalidInvitation;
use Phil\Invitations\Identifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
final class IdentifierTest extends TestCase
{
    public function testTheValidIdentifiersComeBackUnchanged(): void
    {
        self::assertSame('organization:42', Identifier::scope('organization:42'));
        self::assertSame('Course/intro_php-2.0', Identifier::scope('Course/intro_php-2.0'));
        self::assertSame(str_repeat('s', 100), Identifier::scope(str_repeat('s', 100)));
        self::assertSame('7', Identifier::scope('7'));
        self::assertSame('member 7 ✓', Identifier::member('member 7 ✓'));
        self::assertSame(str_repeat('m', 191), Identifier::member(str_repeat('m', 191)));
        self::assertSame(str_repeat('0a', 16), Identifier::invitation(str_repeat('0a', 16)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedScopes(): iterable
    {
        yield 'empty' => [''];
        yield 'starts with a dot' => ['.scope'];
        yield 'starts with a slash' => ['/scope'];
        yield 'space' => ['my scope'];
        yield '101 characters' => [str_repeat('s', 101)];
        yield 'new line at the end' => ["scope\n"];
        yield 'accent' => ['écoles'];
    }

    #[DataProvider('refusedScopes')]
    public function testAScopeIsRefused(string $scope): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('A scope is 1 to 100 letters');

        Identifier::scope($scope);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield '192 bytes' => [str_repeat('m', 192)];
        yield 'an email address' => ['ada@example.org'];
        yield 'control character' => ["member\x00"];
        yield 'invalid utf-8' => ["\xFF"];
    }

    #[DataProvider('refusedMembers')]
    public function testAMemberIsRefused(string $member): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 191 bytes');

        Identifier::member($member);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedInvitations(): iterable
    {
        yield 'short' => [str_repeat('a', 31)];
        yield 'long' => [str_repeat('a', 33)];
        yield 'uppercase' => [str_repeat('A', 32)];
        yield 'new line at the end' => [str_repeat('a', 32)."\n"];
    }

    #[DataProvider('refusedInvitations')]
    public function testAnInvitationIdentifierIsRefused(string $invitationId): void
    {
        $this->expectException(InvalidInvitation::class);
        $this->expectExceptionMessageIsOrContains('An invitation identifier is 32 lowercase hexadecimal digits.');

        Identifier::invitation($invitationId);
    }
}
