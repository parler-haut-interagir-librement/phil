<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Unit\Infrastructure\Saml;

use DateTimeImmutable;
use Phil\IdentityClientBundle\Infrastructure\Saml\SamlSignInListener;
use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use Phil\IdentityClientBundle\Tests\Unit\Infrastructure\TokenFixture;
use Phil\SamlSp\Attribute\SamlIdentity;
use Phil\SamlSpBundle\Infrastructure\Security\SamlAttributes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;

#[CoversClass(SamlSignInListener::class)]
final class SamlSignInListenerTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    public function testASamlSignInIsDatedApartFromTheInstantOfItsAuthentication(): void
    {
        self::assertSame([TokenAttribute::SAML_SIGNED_IN_AT => self::NOW, TokenAttribute::AUTHENTICATED_AT => self::NOW - 500], $this->attributes(self::NOW - 500));
    }

    public function testAnAuthenticationInTheFutureIsTheSignIn(): void
    {
        self::assertSame([TokenAttribute::SAML_SIGNED_IN_AT => self::NOW, TokenAttribute::AUTHENTICATED_AT => self::NOW], $this->attributes(self::NOW + 60));
    }

    public function testAnotherAuthenticatorIsLeftAlone(): void
    {
        self::assertSame([], $this->attributes(null));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function attributes(?int $authenticatedAt): array
    {
        $passport = new SelfValidatingPassport(new UserBadge('acme|n-1'));
        if (null !== $authenticatedAt) {
            $passport->setAttribute(SamlAttributes::IDENTITY, new SamlIdentity('https://sts.example.test/', 'n-1', null, null, new DateTimeImmutable('@'.$authenticatedAt), null, null, '_a', [], []));
        }

        $token = TokenFixture::token();
        new SamlSignInListener(new MockClock(new DateTimeImmutable('@'.self::NOW)))(new AuthenticationTokenCreatedEvent($token, $passport));

        return $token->getAttributes();
    }
}
