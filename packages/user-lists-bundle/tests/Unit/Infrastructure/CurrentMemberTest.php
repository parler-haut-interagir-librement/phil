<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Infrastructure;

use Phil\UserListsBundle\Application\Exception\MemberNotIdentified;
use Phil\UserListsBundle\Infrastructure\Security\CurrentMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(CurrentMember::class)]
#[CoversClass(MemberNotIdentified::class)]
final class CurrentMemberTest extends TestCase
{
    public function testNobodyIsSignedIn(): void
    {
        self::assertNull(new CurrentMember(new TokenStorage())->current());
    }

    public function testTheUserIdentifierIsTheMember(): void
    {
        self::assertSame('ada', $this->signedIn('ada')->current());
    }

    public function testAnEmailAddressIsNoMemberAndStaysOutOfTheTrace(): void
    {
        try {
            $this->signedIn('ada@example.com')->current();
            self::fail('An email address is no member.');
        } catch (MemberNotIdentified $memberNotIdentified) {
            self::assertStringContainsString('"phil_user_lists.pages.current_member"', $memberNotIdentified->getMessage());
            self::assertNull($memberNotIdentified->getPrevious());
            self::assertStringNotContainsString('ada@example.com', $memberNotIdentified->getMessage().$memberNotIdentified->getTraceAsString());
        }
    }

    private function signedIn(string $identifier): CurrentMember
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser($identifier, null), 'main'));

        return new CurrentMember($tokens);
    }
}
