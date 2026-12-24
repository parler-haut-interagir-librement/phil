<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use Phil\UserBlocksBundle\Application\Exception\MemberNotIdentified;
use Phil\UserBlocksBundle\Infrastructure\Security\CurrentMember;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(CurrentMember::class)]
final class CurrentMemberTest extends TestCase
{
    public function testTheMemberIsTheIdentifierOfTheToken(): void
    {
        $tokens = new TokenStorage();
        $current = new CurrentMember($tokens);

        self::assertNull($current->current());

        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('member-1', null), 'main'));
        self::assertSame('member-1', $current->current());

        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('a@b.example', null), 'main'));

        $this->expectExceptionObject(MemberNotIdentified::byTheToken());
        $current->current();
    }
}
