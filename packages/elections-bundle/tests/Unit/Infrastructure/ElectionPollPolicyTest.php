<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Infrastructure\Poll\ElectionPollPolicy;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\Poll\BallotKind;
use Phil\Poll\PollRules;
use Phil\PollBundle\Application\Contract\PollPolicy;
use Phil\PollBundle\Domain\Model\Poll;
use Phil\PollBundle\Domain\Status\ResultsVisibility;
use Phil\PollBundle\Domain\ValueObject\PollOption;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElectionPollPolicy::class)]
#[CoversClass(ElectionPolls::class)]
final class ElectionPollPolicyTest extends TestCase
{
    public function testAnyOtherPollIsLeftToThePolicyDecorated(): void
    {
        $world = new World();
        $page = ResourceReference::of('page', '42');
        $ann = ResourceReference::of('member', 'ann');

        foreach ([true, false] as $answer) {
            $policy = new ElectionPollPolicy($this->inner($answer), $world->desk);

            self::assertSame($answer, $policy->mayCreate($ann, $page));
            self::assertSame($answer, $policy->mayCreate($ann, null));
            self::assertSame($answer, $policy->mayVote($this->poll($page), $ann));
            self::assertSame($answer, $policy->mayVote($this->poll(null), $ann));
            self::assertSame($answer, $policy->mayManage($this->poll($page), $ann));
            self::assertSame($answer, $policy->mayManage($this->poll(null), null));
        }
    }

    public function testThePollOfAnElectionIsCreatedAndManagedByItsElectionAlone(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $reference = ElectionPolls::reference($election->id());
        $poll = $world->polls->get((string) $election->pollId());
        $policy = new ElectionPollPolicy($this->inner(true), $world->desk);

        self::assertSame('phil_election', $reference->key);
        self::assertSame($election->id(), $reference->id);
        self::assertSame($election->id(), ElectionPolls::electionOf($reference));
        self::assertNull(ElectionPolls::electionOf(ResourceReference::of('page', $election->id())));
        self::assertNull(ElectionPolls::electionOf(null));

        self::assertTrue($policy->mayCreate($reference, $reference));
        self::assertFalse($policy->mayCreate(ResourceReference::of('member', 'boss'), $reference));
        self::assertFalse($policy->mayCreate(ElectionPolls::reference('01JDRZ00000000000000000000'), $reference));
        self::assertTrue($policy->mayManage($poll, $reference));
        self::assertFalse($policy->mayManage($poll, ResourceReference::of('member', 'boss')));
        self::assertFalse($policy->mayManage($poll, null));
        self::assertFalse($world->polls->maySeeResults($poll, ResourceReference::of('member', 'judge')));
    }

    public function testAMemberVotesWhileTheBallotIsOpenAndTheElectionPolicySays(): void
    {
        $world = new World();
        [$election] = $world->voting();
        $poll = $world->polls->get((string) $election->pollId());
        $policy = new ElectionPollPolicy($this->inner(false), $world->desk);

        self::assertTrue($policy->mayVote($poll, ResourceReference::of('member', 'eve')));
        self::assertFalse($policy->mayVote($poll, ResourceReference::of('group', 'eve')));
        self::assertFalse($policy->mayVote($this->poll(ElectionPolls::reference('01JDRZ00000000000000000000')), ResourceReference::of('member', 'eve')));
        self::assertFalse($policy->mayVote($this->poll(ElectionPolls::reference($election->id())), ResourceReference::of('member', 'eve')));

        $world->at('2026-12-15 18:00:00', $election->id());

        self::assertFalse($policy->mayVote($poll, ResourceReference::of('member', 'eve')));
    }

    private function inner(bool $answer): PollPolicy
    {
        return new readonly class($answer) implements PollPolicy {
            public function __construct(
                private bool $answer,
            ) {
            }

            public function mayCreate(ResourceReference $actor, ?ResourceReference $subject): bool
            {
                return $this->answer;
            }

            public function mayVote(Poll $poll, ResourceReference $voter): bool
            {
                return $this->answer;
            }

            public function mayManage(Poll $poll, ?ResourceReference $actor): bool
            {
                return $this->answer;
            }
        };
    }

    private function poll(?ResourceReference $subject): Poll
    {
        return Poll::create(
            '0192f3c4-0000-7000-8000-000000000001',
            'Who?',
            [PollOption::of('a', 'A'), PollOption::of('b', 'B')],
            PollRules::of(BallotKind::Ranked, ['a', 'b'], 1, 2),
            'meek_stv',
            false,
            ResultsVisibility::Always,
            ResourceReference::of('member', 'boss'),
            new DateTimeImmutable('2026-12-04 10:00:00 UTC'),
            $subject,
        );
    }
}
