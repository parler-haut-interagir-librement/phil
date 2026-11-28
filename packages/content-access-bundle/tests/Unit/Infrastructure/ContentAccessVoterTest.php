<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Entitlement\Grant;
use Phil\ContentAccess\Entitlement\InMemoryEntitlements;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccessBundle\Application\ContentAccess;
use Phil\ContentAccessBundle\Infrastructure\Security\ContentAccessVoter;
use Phil\ContentAccessBundle\Infrastructure\Security\TokenViewers;
use Phil\ContentAccessBundle\Tests\Fixtures\Article;
use Phil\ContentAccessBundle\Tests\Fixtures\Policies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(ContentAccessVoter::class)]
final class ContentAccessVoterTest extends TestCase
{
    public function testItSupportsItsTwoAttributesOnPoliciesAndProtectedContents(): void
    {
        $voter = $this->voter();

        self::assertTrue($voter->supportsAttribute(ContentAccessVoter::READ));
        self::assertTrue($voter->supportsAttribute(ContentAccessVoter::VIEW));
        self::assertFalse($voter->supportsAttribute('phil_content_access.edit'));
        self::assertTrue($voter->supportsType(AccessPolicy::class));
        self::assertTrue($voter->supportsType(Article::class));
        self::assertFalse($voter->supportsType(stdClass::class));
        self::assertFalse($voter->supportsType('string'));
    }

    public function testItAbstainsOnAnotherAttributeOrSubject(): void
    {
        $voter = $this->voter();
        $token = new NullToken();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, AccessPolicy::public(), ['phil_content_access.edit']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, new stdClass(), [ContentAccessVoter::READ]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, [ContentAccessVoter::VIEW]));
    }

    public function testReadAsksForTheWholeContent(): void
    {
        $voter = $this->voter();
        $policy = Policies::feature('tier:gold');

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('ada'), $policy, [ContentAccessVoter::READ]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token('bob'), $policy, [ContentAccessVoter::READ]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new NullToken(), new Article('a', AccessPolicy::public()), [ContentAccessVoter::READ]));
    }

    public function testViewAsksWhetherTheContentAppearsAtAll(): void
    {
        $voter = $this->voter();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('bob'), Policies::feature('tier:gold'), [ContentAccessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('bob'), Policies::role('ROLE_EDITOR'), [ContentAccessVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->token('bob'), new Article('a', Policies::fact('lesson.done')), [ContentAccessVoter::VIEW]));
    }

    public function testTheTokenAskedAboutDecidesNotTheCurrentOne(): void
    {
        $tokens = new TokenStorage();
        $tokens->setToken($this->token('bob'));

        $voter = $this->voter($tokens);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('ada'), Policies::feature('tier:gold'), [ContentAccessVoter::READ]));
    }

    public function testTheTokensRolesReachTheRule(): void
    {
        $voter = $this->voter();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->token('bob', ['ROLE_EDITOR']), Policies::role('ROLE_EDITOR'), [ContentAccessVoter::READ]));
    }

    public function testARefusalCarriesTheDecisionsCodesOnly(): void
    {
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter()->vote($this->token('bob'), Policies::feature('tier:gold'), [ContentAccessVoter::READ], $vote));
        self::assertSame(['Content access: preview (rule-failed).'], $vote->reasons);
    }

    public function testAGrantCarriesNoReason(): void
    {
        $vote = new Vote();

        $this->voter()->vote($this->token('ada'), Policies::feature('tier:gold'), [ContentAccessVoter::READ], $vote);

        self::assertSame([], $vote->reasons);
    }

    private function voter(?TokenStorage $tokens = null): ContentAccessVoter
    {
        $clock = new MockClock('2026-11-28 10:00:00 UTC');
        $entitlements = new InMemoryEntitlements()->with('ada', new Grant('tier:gold', new DateTimeImmutable('2026-01-01 UTC')));
        $viewers = new TokenViewers($tokens ?? new TokenStorage());

        return new ContentAccessVoter(new ContentAccess(new AccessDecider($entitlements, $clock), $viewers, new PreviewCut(), $clock), $viewers);
    }

    /**
     * @param list<string> $roles
     */
    private function token(string $user, array $roles = ['ROLE_USER']): UsernamePasswordToken
    {
        return new UsernamePasswordToken(new InMemoryUser($user, null, $roles), 'main', $roles);
    }
}
