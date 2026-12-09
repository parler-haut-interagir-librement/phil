<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Phil\WebauthnStepUp\Confirmation;
use Phil\WebauthnStepUp\Memory\InMemoryStore;
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;
use Phil\WebauthnStepUp\Symfony\AuthenticationProofs;
use Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter;
use Phil\WebauthnStepUp\Tests\Support\Credentials;
use Phil\WebauthnStepUp\Tests\Support\ReadOnlyProofsToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\AuthenticationTrustResolver;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(PasskeyConfirmationVoter::class)]
#[CoversClass(AuthenticationProofs::class)]
final class SymfonyTest extends TestCase
{
    private MockClock $clock;

    private InMemoryStore $store;

    private PasskeyConfirmationVoter $voter;

    private SensitiveAction $action;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 10:00:00');
        $this->store = new InMemoryStore();
        $this->voter = new PasskeyConfirmationVoter(new StepUp(new RelyingParty('example.com', ['https://example.com']), new Credentials(), $this->store, $this->store, $this->clock));
        $this->action = new SensitiveAction('site.delete', ['site' => 42], 300);
    }

    public function testAConfirmedActionIsGranted(): void
    {
        $this->store->save(new Confirmation('ada', $this->action->digest(), $this->clock->now()->getTimestamp(), 'id', false));
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->token(), $this->action, [PasskeyConfirmationVoter::ATTRIBUTE], $vote));
        self::assertNull($vote->reAuthenticationAttribute);
        self::assertSame(['The person confirmed this action with a passkey recently enough.'], $vote->reasons);
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->voter->vote($this->token(), $this->action, [PasskeyConfirmationVoter::ATTRIBUTE]));
    }

    public function testAnActionNotConfirmedAsksForAReAuthentication(): void
    {
        $this->store->save(new Confirmation('ada', new SensitiveAction('site.delete', ['site' => 43])->digest(), $this->clock->now()->getTimestamp(), 'id', false));
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->token(), $this->action, [PasskeyConfirmationVoter::ATTRIBUTE], $vote));
        self::assertSame(PasskeyConfirmationVoter::ATTRIBUTE, $vote->reAuthenticationAttribute);
        self::assertSame(['The person must confirm this action with a passkey.'], $vote->reasons);
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote($this->token(), $this->action, [PasskeyConfirmationVoter::ATTRIBUTE]));
    }

    public function testAnAnonymousVisitorIsDenied(): void
    {
        $this->store->save(new Confirmation('', $this->action->digest(), $this->clock->now()->getTimestamp(), 'id', false));

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $this->action, [PasskeyConfirmationVoter::ATTRIBUTE]));
    }

    public function testTheVoterAbstainsOnOtherAttributesAndSubjects(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->token(), $this->action, ['ROLE_ADMIN']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->token(), 'site.delete', [PasskeyConfirmationVoter::ATTRIBUTE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($this->token(), null, [PasskeyConfirmationVoter::ATTRIBUTE]));
    }

    public function testAConfirmationMakesTheTokenRecentlyAuthenticated(): void
    {
        $token = $this->token();
        $token->setAuthenticationProofs(['pwd' => 100, 'hwk' => 2_000_000_000]);

        $resolver = new AuthenticationTrustResolver(clock: $this->clock);

        self::assertTrue(AuthenticationProofs::record($token, new Confirmation('ada', 'd', 1_764_928_800, 'id', false)));
        self::assertSame(['pwd' => 100, 'hwk' => 2_000_000_000, 'user' => 1_764_928_800, 'mfa' => 1_764_928_800], $token->getAuthenticationProofs());

        $token = $this->token();
        AuthenticationProofs::record($token, new Confirmation('ada', 'd', $this->clock->now()->getTimestamp(), 'id', true));

        self::assertSame(['swk', 'user', 'mfa'], array_keys($token->getAuthenticationProofs()));
        self::assertTrue($resolver->isAuthenticatedVeryRecently($token));
    }

    public function testATokenWithoutProofsKeepsNone(): void
    {
        $token = self::createStub(TokenInterface::class);

        self::assertFalse(AuthenticationProofs::record($token, new Confirmation('ada', 'd', 1, 'id', false)));
        self::assertFalse(AuthenticationProofs::record(new ReadOnlyProofsToken(), new Confirmation('ada', 'd', 1, 'id', false)));
    }

    public function testAProofOfTimeZeroIsKeptAsItIs(): void
    {
        $token = self::token();
        AuthenticationProofs::record($token, new Confirmation('ada', 'd', 0, 'id', false));

        self::assertSame(['hwk' => 0, 'user' => 0, 'mfa' => 0], $token->getAuthenticationProofs());
    }

    private function token(): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new InMemoryUser('ada', null), 'main');
    }
}
