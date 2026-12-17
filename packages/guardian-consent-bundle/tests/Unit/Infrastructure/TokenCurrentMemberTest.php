<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Infrastructure;

use Phil\GuardianConsentBundle\Infrastructure\Security\TokenCurrentMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(TokenCurrentMember::class)]
final class TokenCurrentMemberTest extends TestCase
{
    public function testTheMemberIsTheIdentifierOfTheUserSignedIn(): void
    {
        self::assertSame('member-1', new TokenCurrentMember($this->signedIn('member-1'))->current()?->value);
    }

    public function testAUserSignedInByAddressIsNobody(): void
    {
        self::assertNull(new TokenCurrentMember($this->signedIn('ada@example.org'))->current());
    }

    public function testNobodyIsSignedInWithoutAToken(): void
    {
        self::assertNull(new TokenCurrentMember(new TokenStorage())->current());
        self::assertNull(new TokenCurrentMember()->current());
    }

    private function signedIn(string $identifier): TokenStorage
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($identifier, 'x'), 'main'));

        return $tokens;
    }
}
