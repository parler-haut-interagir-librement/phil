<?php

declare(strict_types=1);

namespace Phil\ElectionsBundle\Tests\Unit\Application;

use Phil\ElectionsBundle\Application\Ballots;
use Phil\ElectionsBundle\Application\Contract\ElectionPolicyInterface;
use Phil\ElectionsBundle\Application\ElectionDesk;
use Phil\ElectionsBundle\Application\ElectionPolls;
use Phil\ElectionsBundle\Domain\Exception\ActionNotAllowed;
use Phil\ElectionsBundle\Domain\Exception\ElectionNotFound;
use Phil\ElectionsBundle\Domain\Exception\InvalidElection;
use Phil\ElectionsBundle\Domain\Model\Election;
use Phil\ElectionsBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\ElectionsBundle\Tests\Unit\Fixture\World;
use Phil\Poll\Ballot;
use Phil\Poll\Exception\InvalidBallot;
use Phil\PollBundle\Application\CastVote;
use Phil\PollBundle\Domain\Exception\AlreadyVoted;
use Phil\Resource\ResourceReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Ballots::class)]
final class BallotsTest extends TestCase
{
    use AssertsThrown;

    public function testAMemberRanksTheCandidatesOnAnAnonymousBallot(): void
    {
        $world = new World();
        [$election, [$ann, $bob]] = $world->voting();
        $pollId = (string) $election->pollId();

        self::assertFalse($world->ballots->hasVoted('eve', $election->id()));

        $cast = $world->ballots->vote('eve', $election->id(), [$bob->id(), $ann->id()]);

        self::assertNotNull($cast->receipt);
        self::assertTrue($world->ballots->hasVoted('eve', $election->id()));
        self::assertFalse($world->ballots->hasVoted('fay', $election->id()));
        self::assertSame(1, $world->ballots->turnout($election->id()));
        self::assertEquals(Ballot::of([$bob->id(), $ann->id()]), $world->polls->ballotOfReceipt($pollId, $cast->receipt));
        self::assertTrue($world->polls->hasVoted($pollId, ResourceReference::of('member', 'eve')));
        self::assertThrown(AlreadyVoted::class, null, static fn (): CastVote => $world->ballots->vote('eve', $election->id(), [$ann->id()]));

        $world->ballots->change('eve', $election->id(), [$ann->id()], $cast->receipt);

        self::assertEquals(Ballot::of([$ann->id()]), $world->polls->ballotOfReceipt($pollId, $cast->receipt));
        self::assertThrown(ActionNotAllowed::class, null, static fn () => $world->ballots->change('eve', $election->id(), [$ann->id()], 'not-the-receipt'));
        self::assertThrown(ActionNotAllowed::class, null, static fn () => $world->ballots->change('eve', $election->id(), [$ann->id()]));
        self::assertThrown(ActionNotAllowed::class, null, static fn () => $world->ballots->withdraw('eve', $election->id()));
    }

    public function testAMemberChangesAndWithdrawsANamedBallot(): void
    {
        $world = new World();
        [$election, [$ann, $bob]] = $world->voting(anonymous: false);
        $pollId = (string) $election->pollId();

        self::assertNull($world->ballots->vote('eve', $election->id(), [$ann->id()])->receipt);

        $world->ballots->change('eve', $election->id(), [$bob->id(), $ann->id()]);

        self::assertEquals(Ballot::of([$bob->id(), $ann->id()]), $world->polls->ballotOf($pollId, ResourceReference::of('member', 'eve')));

        $world->ballots->withdraw('eve', $election->id());

        self::assertFalse($world->ballots->hasVoted('eve', $election->id()));
        self::assertThrown(ActionNotAllowed::class, null, static fn () => $world->ballots->withdraw('eve', $election->id()));
        self::assertThrown(ActionNotAllowed::class, null, static fn () => $world->ballots->change('eve', $election->id(), [$ann->id()]));
    }

    public function testARankingOffTheBallotIsRefused(): void
    {
        $world = new World();
        [$election, [$ann]] = $world->voting();

        self::assertThrown(InvalidBallot::class, null, static fn (): CastVote => $world->ballots->vote('eve', $election->id(), [$ann->id(), $ann->id()]));
        self::assertThrown(InvalidBallot::class, null, static fn (): CastVote => $world->ballots->vote('eve', $election->id(), ['01JDRZ00000000000000000000']));
        self::assertThrown(InvalidBallot::class, null, static fn (): CastVote => $world->ballots->vote('eve', $election->id(), []));
    }

    public function testNoBallotBeforeItOpensNorAfterItCloses(): void
    {
        $world = new World();
        $election = $world->nominating();

        self::assertThrown(ActionNotAllowed::class, 'Neither the primary nor the ballot of this election is open.', static fn (): CastVote => $world->ballots->vote('eve', $election->id(), []));
        self::assertFalse($world->ballots->hasVoted('eve', $election->id()));
        self::assertSame(0, $world->ballots->turnout($election->id()));

        [$voting, [$ann]] = $world->voting();
        $world->ballots->vote('eve', $voting->id(), [$ann->id()]);
        $world->clock->modify('2026-12-15 18:00:00 UTC');

        self::assertThrown(ActionNotAllowed::class, 'This poll is not open.', static fn (): CastVote => $world->ballots->vote('fay', $voting->id(), [$ann->id()]));

        $world->cycle->advance($voting->id());

        self::assertThrown(ActionNotAllowed::class, 'Neither the primary nor the ballot of this election is open.', static fn (): CastVote => $world->ballots->vote('fay', $voting->id(), [$ann->id()]));
        self::assertThrown(ActionNotAllowed::class, 'Neither the primary nor the ballot of this election is open.', static fn () => $world->ballots->change('eve', $voting->id(), [$ann->id()]));
        self::assertThrown(ActionNotAllowed::class, 'Neither the primary nor the ballot of this election is open.', static fn () => $world->ballots->withdraw('eve', $voting->id()));
        self::assertTrue($world->ballots->hasVoted('eve', $voting->id()));
        self::assertSame(1, $world->ballots->turnout($voting->id()));
    }

    public function testThePolicyDecidesWhoVotes(): void
    {
        $world = new World();
        [$election, [$ann]] = $world->voting();
        $policy = new class implements ElectionPolicyInterface {
            public function mayManage(string $member, string $scope): bool
            {
                return false;
            }

            public function mayStand(string $member, Election $election): bool
            {
                return true;
            }

            public function mayVote(string $member, Election $election): bool
            {
                return 'eve' === $member;
            }

            public function mayScrutinize(string $member, Election $election): bool
            {
                return false;
            }
        };
        $ballots = new Ballots(new ElectionDesk($world->store, $policy), $world->polls);

        self::assertNotNull($ballots->vote('eve', $election->id(), [$ann->id()])->receipt);
        self::assertThrown(ActionNotAllowed::class, 'You may not vote in this election.', static fn (): CastVote => $ballots->vote('fay', $election->id(), [$ann->id()]));
        self::assertThrown(ActionNotAllowed::class, 'You may not vote in this election.', static fn () => $ballots->withdraw('fay', $election->id()));
    }

    public function testAnUnknownElectionOrMember(): void
    {
        $world = new World();
        [$election, [$ann]] = $world->voting();

        self::assertThrown(ElectionNotFound::class, null, static fn (): CastVote => $world->ballots->vote('eve', '01JDRZ00000000000000000000', []));
        self::assertThrown(ElectionNotFound::class, null, static fn (): int => $world->ballots->turnout('01JDRZ00000000000000000000'));
        self::assertThrown(InvalidElection::class, null, static fn (): CastVote => $world->ballots->vote('e@ve', $election->id(), [$ann->id()]));
        self::assertThrown(InvalidElection::class, null, static fn (): bool => $world->ballots->hasVoted('e@ve', $election->id()));
    }

    public function testABallotWhosePollIsGoneIsRefused(): void
    {
        $world = new World();
        [$election, $candidacies] = $world->voting();
        $world->polls->delete((string) $election->pollId(), ElectionPolls::reference($election->id()));

        self::assertThrown(ActionNotAllowed::class, null, static fn (): CastVote => $world->ballots->vote('eve', $election->id(), [$candidacies[0]->id()]));
    }

    public function testABallotChangedOnceThePollClosedIsRefused(): void
    {
        $world = new World();
        [$election, $candidacies] = $world->voting(anonymous: false);
        $world->ballots->vote('eve', $election->id(), [$candidacies[0]->id()]);
        $world->clock->modify('2026-12-15 18:00:00 UTC');

        self::assertThrown(ActionNotAllowed::class, null, static function () use ($world, $election, $candidacies): void {
            $world->ballots->change('eve', $election->id(), [$candidacies[1]->id()]);
        });
    }

    public function testAFormSentTwiceIsToldTheVoteWasTaken(): void
    {
        $world = new World();
        [$election, [$ann]] = $world->voting();
        $receipt = $world->ballots->vote('eve', $election->id(), [$ann->id()])->receipt;
        self::assertNotNull($receipt);
        $again = static fn (): CastVote => $world->ballots->vote('eve', $election->id(), ['not-on-the-ballot']);

        self::assertThrown(AlreadyVoted::class, null, $again);

        $world->clock->modify('2026-12-15 18:00:00 UTC');
        self::assertThrown(AlreadyVoted::class, null, $again);

        $world->cycle->advance($election->id());
        self::assertThrown(AlreadyVoted::class, null, $again);
        self::assertSame(1, $world->ballots->turnout($election->id()));
        self::assertEquals(Ballot::of([$ann->id()]), $world->polls->ballotOfReceipt((string) $election->pollId(), $receipt));
    }
}
