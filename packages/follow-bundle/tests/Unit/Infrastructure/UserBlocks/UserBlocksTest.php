<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Tests\Unit\Infrastructure\UserBlocks;

use Override;
use Phil\FollowBundle\Application\AutoFollow;
use Phil\FollowBundle\Application\Exception\FollowRefused;
use Phil\FollowBundle\Application\FollowOutcome;
use Phil\FollowBundle\Application\Follows;
use Phil\FollowBundle\Application\FollowTypes;
use Phil\FollowBundle\Application\Handler\FanOutActivityHandler;
use Phil\FollowBundle\Application\Mutuals;
use Phil\FollowBundle\Domain\Model\Follow;
use Phil\FollowBundle\Domain\Status\FollowLevel;
use Phil\FollowBundle\Infrastructure\UserBlocks\SeverOnBlock;
use Phil\FollowBundle\Infrastructure\UserBlocks\UserBlocksInteractions;
use Phil\FollowBundle\Tests\Fixtures\Stage;
use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(UserBlocksInteractions::class)]
#[CoversClass(SeverOnBlock::class)]
#[CoversClass(Follows::class)]
#[CoversClass(Mutuals::class)]
#[CoversClass(AutoFollow::class)]
#[CoversClass(FanOutActivityHandler::class)]
final class UserBlocksTest extends TestCase
{
    private Stage $stage;

    #[Override]
    protected function setUp(): void
    {
        $this->stage = new Stage();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sides(): iterable
    {
        yield 'the followed member blocks' => ['bob', 'ann'];
        yield 'the follower blocks' => ['ann', 'bob'];
    }

    #[DataProvider('sides')]
    public function testABlockRefusesTheFollowOfAMemberAsAnySubjectOneMayNotFollow(string $blocker, string $blocked): void
    {
        $this->stage->blocks->block($blocker, $blocked);
        $bob = Stage::subject('member', 'bob');

        self::assertFalse($this->stage->autoFollow()->created('ann', $bob));
        self::assertSame(FollowOutcome::Done, $this->stage->follows()->follow('ann', $bob, FollowLevel::Ignoring), 'ignoring asks nothing of the other');

        $this->expectException(FollowRefused::class);
        $this->expectExceptionMessageIs('The member may not follow this subject.');

        $this->stage->follows()->follow('ann', $bob);
    }

    public function testABlockSaysNothingOfASubjectOfAnotherType(): void
    {
        $this->stage->blocks->block('bob', 'ann');

        self::assertSame(FollowOutcome::Done, $this->stage->follows()->follow('ann', Stage::subject('thread', 'bob')));
        self::assertTrue($this->stage->autoFollow()->created('ann', Stage::subject('forum', 'bob')));
    }

    #[DataProvider('sides')]
    public function testABlockRefusesAMutualRelationshipEvenAskedForByTheOther(string $blocker, string $blocked): void
    {
        $this->stage->mutuals()->request('bob', 'ann');
        $this->stage->blocks->block($blocker, $blocked);

        try {
            $this->stage->mutuals()->request('ann', 'bob');
            self::fail('The relationship is refused.');
        } catch (FollowRefused $followRefused) {
            self::assertSame('The member may not follow this subject.', $followRefused->getMessage());
        }

        self::assertFalse($this->stage->mutuals()->areMutual('ann', 'bob'));
    }

    public function testAMutedFollowerFollowsWithoutANotification(): void
    {
        $this->stage->blocks->mute('bob', 'ann');

        self::assertSame(FollowOutcome::Done, $this->stage->follows()->follow('ann', Stage::subject('member', 'bob')));
        self::assertInstanceOf(Follow::class, $this->stage->follows->find('ann', Stage::subject('member', 'bob')));
        self::assertSame([], $this->stage->sent(FollowTypes::FOLLOWED));

        $this->stage->follows()->follow('cy', Stage::subject('member', 'bob'));
        self::assertSame(['bob'], $this->stage->recipients(FollowTypes::FOLLOWED));
    }

    public function testTheActivityOfAMemberReachesNoneOfThoseWhoMuteIgnoreOrBlockThem(): void
    {
        $thread = Stage::subject('thread', '1');

        foreach (['ann', 'bob', 'cy', 'dee', 'eve'] as $member) {
            $this->stage->follows()->follow($member, $thread);
        }

        $this->stage->blocks->mute('ann', 'zed');
        $this->stage->blocks->ignore('bob', 'zed');
        $this->stage->blocks->block('cy', 'zed');
        $this->stage->blocks->block('zed', 'dee');

        $this->stage->activities()->publish($thread, 'reply.created', 'zed');
        self::assertSame(['eve'], $this->stage->recipients(FollowTypes::ACTIVITY));
        self::assertSame(1, $this->stage->number('SELECT COUNT(*) FROM phil_follow_deliveries'), 'nothing is claimed for the others');

        $this->stage->activities()->publish(Stage::subject('thread', '1'), 'thread.closed');
        self::assertSame(['ann', 'bob', 'cy', 'dee'], $this->stage->recipients(FollowTypes::ACTIVITY) |> (static fn (array $all): array => array_values(array_diff($all, ['eve']))), 'an activity without an actor reaches everyone');
    }

    public function testABlockEndsWhatJoinedTheTwoMembers(): void
    {
        $this->listen();
        $ann = Stage::subject('member', 'ann');
        $bob = Stage::subject('member', 'bob');
        $cy = Stage::subject('member', 'cy');
        $this->stage->follows()->follow('ann', $bob);
        $this->stage->follows()->follow('ann', $cy);
        $this->stage->ports->approvers['member:ann'] = 'ann';
        $this->stage->follows()->follow('bob', $ann);
        $this->stage->mutuals()->request('ann', 'bob');
        $this->stage->mutuals()->request('ann', 'cy');

        $this->stage->blocks->block('bob', 'ann');

        self::assertNotInstanceOf(Follow::class, $this->stage->follows->find('ann', $bob));
        self::assertInstanceOf(Follow::class, $this->stage->follows->find('ann', $cy));
        self::assertFalse($this->stage->follows()->state('bob', $ann)->pending);
        self::assertFalse($this->stage->mutuals()->pending('ann', 'bob'));
        self::assertTrue($this->stage->mutuals()->pending('ann', 'cy'));
    }

    public function testTheBlockerStopsFollowingToo(): void
    {
        $this->listen();
        $this->stage->follows()->follow('bob', Stage::subject('member', 'ann'));

        $this->stage->blocks->block('bob', 'ann');

        self::assertNotInstanceOf(Follow::class, $this->stage->follows->find('bob', Stage::subject('member', 'ann')));
    }

    public function testNoOtherMeasureEndsAFollow(): void
    {
        $this->listen();
        $this->stage->follows()->follow('bob', Stage::subject('member', 'ann'));

        $this->stage->blocks->mute('bob', 'ann');
        $this->stage->blocks->ignore('bob', 'ann');
        $this->stage->blocks->restrict('bob', Target::group('ann'), RestrictionLevel::Ignore);

        self::assertInstanceOf(Follow::class, $this->stage->follows->find('bob', Stage::subject('member', 'ann')));
    }

    public function testABlockStandsWithoutRelationshipsAndForAnIdentifierNoFollowHolds(): void
    {
        $this->listen(false);
        $this->stage->follows()->follow('bob', Stage::subject('member', 'ann'));

        $this->stage->blocks->block('bob', 'ann');
        $this->stage->blocks->block('bob', 'Zoé Tremblay');
        $this->stage->blocks->block('Zoé Tremblay', 'bob');

        self::assertNotInstanceOf(Follow::class, $this->stage->follows->find('bob', Stage::subject('member', 'ann')));
        self::assertCount(2, $this->stage->blocks->restrictionsOf('bob'));
    }

    private function listen(bool $mutuals = true): void
    {
        $this->stage->blockEvents->addListener(RestrictionAdded::class, new SeverOnBlock($this->stage->follows(), $this->stage->mutuals($mutuals)));
    }
}
