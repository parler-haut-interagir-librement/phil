<?php

declare(strict_types=1);

namespace Phil\ReputationBundle\Tests\Unit\Infrastructure;

use Phil\ReputationBundle\Application\Exception\MemberNotIdentified;
use Phil\ReputationBundle\Infrastructure\Security\CurrentMember;
use Phil\ReputationBundle\Infrastructure\Security\ReputationVoter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManager;
use Symfony\Component\Security\Core\Authorization\Voter\RoleVoter;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

#[CoversClass(CurrentMember::class)]
#[CoversClass(ReputationVoter::class)]
#[CoversClass(MemberNotIdentified::class)]
final class SecurityTest extends TestCase
{
    public function testTheMemberIsTheUserOfTheToken(): void
    {
        self::assertNull(new CurrentMember(new TokenStorage())->current());
        self::assertSame('ada', new CurrentMember($this->signedIn('ada', 'ROLE_USER'))->current());
    }

    /**
     * The trace of a previous exception may hold the address.
     */
    public function testAnAddressIsNoMemberAndIsNotRepeated(): void
    {
        try {
            new CurrentMember($this->signedIn('ada@example.org', 'ROLE_USER'))->current();
            self::fail('An address is refused.');
        } catch (MemberNotIdentified $memberNotIdentified) {
            self::assertStringNotContainsString('ada@example.org', $memberNotIdentified->getMessage());
            self::assertNull($memberNotIdentified->getPrevious());
        }
    }

    public function testWhoModeratesAndCorrects(): void
    {
        $review = ReputationVoter::REVIEW;
        $correct = ReputationVoter::CORRECT;

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote('ROLE_MODERATOR', $review, null));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote('ROLE_MODERATOR', $correct, 'bob'));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote('ROLE_MODERATOR', $correct, 'ada', 'Nobody corrects their own reputation.'));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote('ROLE_USER', $review, null, 'The user does not hold the role of the moderators of the reputation.'));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote('ROLE_USER', $correct, 'bob', 'The user does not hold the role of the moderators of the reputation.'));

        foreach ([[$review, 'bob'], [$correct, null], [$correct, new stdClass()], ['ROLE_MODERATOR', null]] as [$attribute, $subject]) {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote('ROLE_MODERATOR', $attribute, $subject));
        }
    }

    private function vote(string $role, string $attribute, mixed $subject, ?string $reason = null): int
    {
        $storage = $this->signedIn('ada', $role);
        $token = $storage->getToken();
        self::assertNotNull($token);
        $voter = new ReputationVoter(new AccessDecisionManager([new RoleVoter()]), new CurrentMember($storage), 'ROLE_MODERATOR');
        $vote = new Vote();
        $result = $voter->vote($token, $subject, [$attribute], $vote);
        self::assertSame(null === $reason ? [] : [$reason], $vote->reasons);
        // Without a vote to explain, the answer is the same.
        self::assertSame($result, $voter->vote($token, $subject, [$attribute]));

        return $result;
    }

    private function signedIn(string $name, string $role): TokenStorage
    {
        $storage = new TokenStorage();
        $user = new InMemoryUser($name, null, [$role]);
        $storage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        return $storage;
    }
}
