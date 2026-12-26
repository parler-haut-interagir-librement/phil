<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Tests\Functional;

use Phil\IdentityClientBundle\Application\Event\LocalSessionEnded;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEndReason;
use Phil\IdentityClientBundle\Application\Event\TokensRefreshed;
use Phil\IdentityClientBundle\Application\Event\UserSignedIn;
use Phil\IdentityClientBundle\Application\Exception\DelegatedSignInRefusedException;
use Phil\IdentityClientBundle\Infrastructure\Security\DelegationGuard;
use Phil\IdentityClientBundle\Infrastructure\Security\SerializedTokenRefreshListener;
use Phil\IdentityClientBundle\Infrastructure\Security\SignInListener;
use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use Phil\IdentityClientBundle\Tests\Functional\App\FakeOidcProvider;
use Phil\IdentityClientBundle\Tests\Unit\Infrastructure\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LogLevel;
use Symfony\Component\HttpFoundation\Response;

#[CoversClass(DelegationGuard::class)]
#[CoversClass(DelegatedSignInRefusedException::class)]
#[CoversClass(SignInListener::class)]
#[CoversClass(SerializedTokenRefreshListener::class)]
final class DelegationTest extends FunctionalTestCase
{
    private const array ACTOR = ['sub' => 'support-7', 'iss' => 'https://desk.example.test'];

    public function testASignInOnBehalfOfSomeoneIsRefusedByDefaultBeforeTheAccountIsTouched(): void
    {
        $this->boot();

        $response = $this->signIn(['act' => self::ACTOR]);

        self::assertSame('http://localhost/', $response->headers->get('Location'));
        self::assertNull($this->securityToken());
        self::assertNull($this->provisioner()->last);
        self::assertSame([], $this->events()->of(UserSignedIn::class));
        self::assertContains(
            ['level' => LogLevel::WARNING, 'context' => ['subject' => 'subject-1', 'actor' => 'support-7', 'actor_issuer' => 'https://desk.example.test']],
            $this->logger()->records,
        );
    }

    public function testAnActorNamedByTheUserInfoEndpointIsRefusedToo(): void
    {
        $this->boot(['claims_source' => 'userinfo']);
        $this->provider()->userInfo = ['act' => self::ACTOR];

        $this->signIn();

        self::assertNull($this->securityToken());
        self::assertNull($this->provisioner()->last);
    }

    public function testTheIdTokenIsReadWhenTheClaimsComeFromTheUserInfoEndpoint(): void
    {
        $this->boot(['claims_source' => 'userinfo']);

        $this->signIn(['act' => self::ACTOR]);

        self::assertNull($this->securityToken());
    }

    public function testAnAcceptedOneSaysWhoActs(): void
    {
        $this->boot(['delegation' => ['enabled' => true]]);

        $this->signIn(['act' => self::ACTOR]);

        self::assertSame(Response::HTTP_OK, $this->get('/private')->getStatusCode());
        self::assertSame('support-7', $this->securityToken()?->getAttribute(TokenAttribute::ACTOR));
        self::assertSame('https://desk.example.test', $this->securityToken()->getAttribute(TokenAttribute::ACTOR_ISSUER));
        self::assertEquals([new UserSignedIn('subject-1', FakeOidcProvider::SESSION_ID, null, 'support-7')], $this->events()->of(UserSignedIn::class));
        self::assertContains(
            ['level' => LogLevel::NOTICE, 'context' => ['subject' => 'subject-1', 'actor' => 'support-7', 'actor_issuer' => 'https://desk.example.test']],
            $this->logger()->records,
        );
    }

    public function testAnActorTheProviderDoesNotNameIsRefusedEvenWhenAccepted(): void
    {
        $this->boot(['delegation' => ['enabled' => true]]);

        $this->signIn(['act' => ['client_id' => 'desk']]);

        self::assertNull($this->securityToken());
    }

    #[DataProvider('settings')]
    public function testAnOrdinarySignInHasNoActor(bool $enabled): void
    {
        $this->boot(['delegation' => ['enabled' => $enabled]]);

        $this->signIn();

        self::assertSame(Response::HTTP_OK, $this->get('/private')->getStatusCode());
        self::assertFalse($this->securityToken()?->hasAttribute(TokenAttribute::ACTOR));
        self::assertNull($this->events()->of(UserSignedIn::class)[0]->actor);
        self::assertNotContains(LogLevel::NOTICE, array_column($this->logger()->records, 'level'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function settings(): iterable
    {
        yield 'refused' => [false];
        yield 'accepted' => [true];
    }

    /**
     * @param array<string, mixed> $signedInWith
     * @param array<string, mixed> $renewedWith
     */
    #[DataProvider('otherActors')]
    public function testARenewedIdTokenThatNamesAnotherActorEndsTheSession(array $signedInWith, array $renewedWith): void
    {
        $this->boot(['delegation' => ['enabled' => true], 'refresh' => ['enabled' => true]]);
        $this->signIn($signedInWith);
        $this->provider()->refreshedClaims = $renewedWith;

        $this->clock()->modify('+280 seconds');

        self::assertTrue($this->get('/private')->isRedirection());
        self::assertEquals([new LocalSessionEnded('subject-1', FakeOidcProvider::SESSION_ID, LocalSessionEndReason::DelegationRefused)], $this->events()->of(LocalSessionEnded::class));
        self::assertSame([], $this->events()->of(TokensRefreshed::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function otherActors(): iterable
    {
        yield 'nobody acted' => [[], ['act' => self::ACTOR]];
        yield 'another subject' => [['act' => self::ACTOR], ['act' => ['sub' => 'support-8'] + self::ACTOR]];
        yield 'another issuer' => [['act' => self::ACTOR], ['act' => ['sub' => 'support-7']]];
        yield 'nobody named' => [['act' => self::ACTOR], ['act' => []]];
        yield 'nobody acted, nobody named' => [[], ['act' => []]];
    }

    /**
     * @param array<string, mixed>|null $renewedWith
     */
    #[DataProvider('sameActors')]
    public function testARenewalThatNamesNoOtherActorKeepsTheSession(?array $renewedWith): void
    {
        $this->boot(['delegation' => ['enabled' => true], 'refresh' => ['enabled' => true]]);
        $this->signIn(['act' => self::ACTOR]);
        $this->provider()->refreshedClaims = $renewedWith;

        $this->clock()->modify('+280 seconds');

        self::assertSame(Response::HTTP_OK, $this->get('/private')->getStatusCode());
        self::assertCount(1, $this->events()->of(TokensRefreshed::class));
        self::assertSame('support-7', $this->securityToken()?->getAttribute(TokenAttribute::ACTOR));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null}>
     */
    public static function sameActors(): iterable
    {
        yield 'no ID token' => [null];
        yield 'an ID token without the claim' => [[]];
        yield 'the same actor' => [['act' => self::ACTOR]];
    }

    private function logger(): RecordingLogger
    {
        $logger = $this->container()->get('logger');
        self::assertInstanceOf(RecordingLogger::class, $logger);

        return $logger;
    }
}
