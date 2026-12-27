<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Unit\Infrastructure;

use Phil\IdentityClientBundle\Application\Exception\DelegatedSignInRefusedException;
use Phil\IdentityClientBundle\Infrastructure\Security\DelegationGuard;
use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use Phil\IdentityClientBundle\Tests\Functional\App\FakeOidcProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Oidc\OidcIdToken;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[CoversClass(DelegationGuard::class)]
#[CoversClass(DelegatedSignInRefusedException::class)]
final class DelegationGuardTest extends TestCase
{
    private const array ACTOR = ['sub' => 'support-7', 'iss' => 'https://desk.example.test'];

    public function testTheSessionsLeftFromWhenItWasAcceptedEnd(): void
    {
        $event = $this->refreshed(TokenFixture::token([TokenAttribute::ACTOR => 'support-7']), false);

        self::assertTrue($event->isUserChanged());
        self::assertInstanceOf(DelegatedSignInRefusedException::class, $event->getException());
        self::assertSame('Signing in on behalf of someone else is not accepted.', $event->getException()->getMessageKey());
    }

    public function testTheOtherSessionsStay(): void
    {
        self::assertFalse($this->refreshed(TokenFixture::token(), false)->isUserChanged());
        self::assertFalse($this->refreshed(TokenFixture::token([TokenAttribute::ACTOR => 'support-7']), true)->isUserChanged());
    }

    public function testThePassportOfAnotherAuthenticatorIsLeftAlone(): void
    {
        $passport = new SelfValidatingPassport(new UserBadge('someone', null, ['act' => ['sub' => 'support-7']]));
        $this->guard(false)->onPassport(new CheckPassportEvent(self::createStub(AuthenticatorInterface::class), $passport));

        self::assertNull($passport->getAttribute(TokenAttribute::ACTOR));
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $userInfo
     */
    #[DataProvider('delegations')]
    public function testADelegationIsRefusedUnlessAccepted(array $claims, array $userInfo): void
    {
        $refused = new RecordingLogger();

        try {
            $this->guard(false, $refused)->onPassport($this->checked($this->passport($claims, $userInfo)));
            self::fail('A delegation was accepted.');
        } catch (DelegatedSignInRefusedException) {
        }

        self::assertSame([['level' => LogLevel::WARNING, 'context' => ['subject' => 'subject-1', 'actor' => 'support-7', 'actor_issuer' => 'https://desk.example.test']]], $refused->records);

        $accepted = new RecordingLogger();
        $passport = $this->passport($claims, $userInfo);
        $this->guard(true, $accepted)->onPassport($this->checked($passport));

        self::assertSame('support-7', $passport->getAttribute(TokenAttribute::ACTOR));
        self::assertSame('https://desk.example.test', $passport->getAttribute(TokenAttribute::ACTOR_ISSUER));
        self::assertSame([], $accepted->records);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function delegations(): iterable
    {
        yield 'in the ID token' => [['act' => self::ACTOR], ['sub' => 'subject-1']];
        yield 'in the UserInfo answer' => [[], ['act' => self::ACTOR]];
        yield 'in both, the ID token first' => [['act' => self::ACTOR], ['act' => ['sub' => 'support-8']]];
    }

    public function testAnActorNobodyNamesIsRefusedEvenWhenAccepted(): void
    {
        $this->expectException(DelegatedSignInRefusedException::class);

        $this->guard(true)->onPassport($this->checked($this->passport(['act' => []], [])));
    }

    public function testAPassportWithoutUserIsJudgedOnItsIdToken(): void
    {
        $logger = new RecordingLogger();
        $this->guard(false, $logger)->onPassport($this->checked($this->passportWithoutUser([])));
        self::assertSame([], $logger->records);

        try {
            $this->guard(false, $logger)->onPassport($this->checked($this->passportWithoutUser(['act' => ['sub' => 'support-7']])));
            self::fail('A delegation was accepted.');
        } catch (DelegatedSignInRefusedException) {
        }

        self::assertSame([['level' => LogLevel::WARNING, 'context' => ['subject' => null, 'actor' => 'support-7', 'actor_issuer' => null]]], $logger->records);
    }

    public function testAnOrdinaryPassportIsLeftAlone(): void
    {
        $passport = $this->passport([], []);
        $this->guard(false)->onPassport($this->checked($passport));

        self::assertNull($passport->getAttribute(TokenAttribute::ACTOR));
    }

    public function testAnAcceptedSignInIsLogged(): void
    {
        $logger = new RecordingLogger();
        $this->guard(true, $logger)->onSignIn($this->success(TokenFixture::token()));
        self::assertSame([], $logger->records);

        $this->guard(true, $logger)->onSignIn($this->success(TokenFixture::token([TokenAttribute::ACTOR => 'support-7'])));
        self::assertSame([['level' => LogLevel::NOTICE, 'context' => ['subject' => 'subject-1', 'actor' => 'support-7', 'actor_issuer' => null]]], $logger->records);
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('renewals')]
    public function testARenewedIdTokenIsComparedWithTheSignIn(bool $another, array $claims, array $attributes): void
    {
        $token = TokenFixture::token([TokenAttribute::ID_TOKEN => FakeOidcProvider::encode(['alg' => 'RS256'], $claims, 'sig')] + $attributes);

        self::assertSame($another, $this->guard(true)->hasAnotherActor($token));
    }

    /**
     * @return iterable<string, array{bool, array<string, mixed>, array<string, mixed>}>
     */
    public static function renewals(): iterable
    {
        $actor = [TokenAttribute::ACTOR => 'support-7', TokenAttribute::ACTOR_ISSUER => 'https://desk.example.test'];

        yield 'the same' => [false, ['act' => self::ACTOR], $actor];
        yield 'not said' => [false, [], $actor];
        yield 'nobody, as before' => [false, [], []];
        yield 'another subject' => [true, ['act' => ['sub' => 'support-8'] + self::ACTOR], $actor];
        yield 'another issuer' => [true, ['act' => ['sub' => 'support-7']], $actor];
        yield 'nobody named' => [true, ['act' => []], []];
        yield 'someone new' => [true, ['act' => self::ACTOR], []];
    }

    public function testASessionWithoutAnIdTokenNamesNoOtherActor(): void
    {
        self::assertFalse($this->guard(true)->hasAnotherActor(TokenFixture::token()));
    }

    private function refreshed(TokenInterface $token, bool $accepted): CheckRefreshedUserEvent
    {
        $user = new InMemoryUser('subject-1', null);
        $event = new CheckRefreshedUserEvent($token, $user, $user);
        $this->guard($accepted)->onRefreshedUser($event);

        return $event;
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $userInfo
     */
    private function passport(array $claims, array $userInfo): SelfValidatingPassport
    {
        $passport = new SelfValidatingPassport(new UserBadge('subject-1', null, $userInfo));
        $passport->setAttribute('oidc_token_data', ['id_token' => FakeOidcProvider::encode(['alg' => 'RS256'], $claims, 'sig')]);

        return $passport;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function passportWithoutUser(array $claims): Passport
    {
        $passport = self::createStub(Passport::class);
        $passport->method('getBadge')->willReturn(null);
        $passport->method('getAttribute')->willReturn(['id_token' => FakeOidcProvider::encode(['alg' => 'RS256'], $claims, 'sig')]);

        return $passport;
    }

    private function checked(Passport $passport): CheckPassportEvent
    {
        return new CheckPassportEvent(self::createStub(AuthenticatorInterface::class), $passport);
    }

    private function success(TokenInterface $token): LoginSuccessEvent
    {
        return new LoginSuccessEvent(self::createStub(AuthenticatorInterface::class), $this->passport([], []), $token, new Request(), null, 'main');
    }

    private function guard(bool $accepted, LoggerInterface $logger = new NullLogger()): DelegationGuard
    {
        return new DelegationGuard(new OidcIdToken(new MockClock()), $logger, $accepted);
    }
}
