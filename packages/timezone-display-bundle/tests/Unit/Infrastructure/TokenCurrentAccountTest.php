<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Tests\Unit\Infrastructure;

use Phil\TimezoneDisplayBundle\Infrastructure\Security\TokenCurrentAccount;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(TokenCurrentAccount::class)]
final class TokenCurrentAccountTest extends TestCase
{
    public function testTheAccountIsTheIdentifierOfTheUserSignedIn(): void
    {
        $tokens = new TokenStorage();
        $account = new TokenCurrentAccount($tokens);

        self::assertNull($account->identifier());

        $tokens->setToken(new UsernamePasswordToken(new InMemoryUser('ada', null), 'main'));

        self::assertSame('ada', $account->identifier());
    }

    public function testATokenWithoutAUserNamesNoAccount(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new NullToken());

        self::assertNull(new TokenCurrentAccount($tokens)->identifier());
    }

    public function testWithoutSymfonySecurityNobodyIsSignedIn(): void
    {
        self::assertNull(new TokenCurrentAccount()->identifier());
    }
}
