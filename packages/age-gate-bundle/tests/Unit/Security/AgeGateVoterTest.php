<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Tests\Unit\Security;

use Phil\AgeGateBundle\Infrastructure\Security\AgeGateVoter;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Site;
use Phil\AgeGateBundle\Tests\Unit\Fixture\Table;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

#[CoversClass(AgeGateVoter::class)]
final class AgeGateVoterTest extends TestCase
{
    public function testItAnswersOnlyItsAttribute(): void
    {
        $voter = new AgeGateVoter(new Site()->check);

        self::assertTrue($voter->supportsAttribute('PHIL_AGE_GATE'));
        self::assertFalse($voter->supportsAttribute('ROLE_USER'));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), new Table(18), ['ROLE_USER']));
    }

    public function testItAnswersOnlyAMinimumAgeOrARestrictedContent(): void
    {
        $voter = new AgeGateVoter(new Site()->check);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), new stdClass(), [AgeGateVoter::ATTRIBUTE]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote(new NullToken(), '18', [AgeGateVoter::ATTRIBUTE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), 18, [AgeGateVoter::ATTRIBUTE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), new Table(18), [AgeGateVoter::ATTRIBUTE]));
    }

    public function testItGrantsWhatTheSignalReachesAndNamesTheDecision(): void
    {
        $site = new Site();
        $site->check->declare('14-17');

        $voter = new AgeGateVoter($site->check);

        $vote = new Vote();
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(new NullToken(), new Table(14), [AgeGateVoter::ATTRIBUTE], $vote));
        self::assertSame(['The age gate decided "allowed".'], $vote->reasons);

        $vote = new Vote();
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), 18, [AgeGateVoter::ATTRIBUTE], $vote));
        self::assertSame(['The age gate decided "refused".'], $vote->reasons);
    }

    public function testAVisitorWhoDidNotAnswerIsDeniedUntilTheyDo(): void
    {
        $vote = new Vote();

        self::assertSame(VoterInterface::ACCESS_DENIED, new AgeGateVoter(new Site()->check)->vote(new NullToken(), 18, [AgeGateVoter::ATTRIBUTE], $vote));
        self::assertSame(['The age gate decided "signal-needed".'], $vote->reasons);
    }
}
