<?php

declare(strict_types=1);

namespace Phil\FollowBundle\Tests\Unit\Infrastructure\UserBlocks;

use DateTimeImmutable;
use Override;
use Phil\FollowBundle\Domain\Model\Follow;
use Phil\FollowBundle\Domain\Status\FollowLevel;
use Phil\FollowBundle\Domain\ValueObject\EventPreferences;
use Phil\FollowBundle\Infrastructure\Console\SeverBlockedCommand;
use Phil\FollowBundle\Infrastructure\Doctrine\DbalMemberLinks;
use Phil\FollowBundle\Infrastructure\UserBlocks\SeverBlocked;
use Phil\FollowBundle\Tests\Fixtures\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SeverBlockedCommand::class)]
#[CoversClass(SeverBlocked::class)]
#[CoversClass(DbalMemberLinks::class)]
final class SeverBlockedTest extends TestCase
{
    private Stage $stage;

    #[Override]
    protected function setUp(): void
    {
        $this->stage = new Stage();
    }

    public function testTheLinksOlderThanTheBlockAreCountedThenRemovedThenGone(): void
    {
        $this->link('ann', 'bob');
        $this->stage->mutuals()->request('dee', 'eve');
        $this->link('cy', 'dee');
        $this->stage->blocks->block('bob', 'ann');
        $this->stage->blocks->block('dee', 'eve');

        self::assertSame("Between blocked members, nothing removed: 2 follows, 1 mutual relationships, 1 requests.\n", $this->severed(['--dry-run' => true]));
        self::assertSame([4, 2, 1], $this->counts());

        self::assertSame("Removed between blocked members: 2 follows, 1 mutual relationships, 1 requests.\n", $this->severed());
        self::assertSame([2, 1, 0], $this->counts(), 'What joins cy and dee stays.');
        self::assertSame("Removed between blocked members: 0 follows, 0 mutual relationships, 0 requests.\n", $this->severed());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lighterMeasures(): iterable
    {
        yield 'mute' => ['mute'];
        yield 'ignore' => ['ignore'];
        yield 'a block that ended' => ['expired'];
    }

    #[DataProvider('lighterMeasures')]
    public function testOnlyABlockInForceSevers(string $measure): void
    {
        $this->link('ann', 'bob');

        match ($measure) {
            'mute' => $this->stage->blocks->mute('bob', 'ann'),
            'ignore' => $this->stage->blocks->ignore('bob', 'ann'),
            default => $this->stage->blocks->block('bob', 'ann', $this->stage->clock->now()->modify('+1 hour')),
        };
        $this->stage->clock->modify('+2 hours');

        self::assertSame(['follows' => 0, 'mutuals' => 0, 'requests' => 0], $this->sever()());
        self::assertSame([2, 1, 0], $this->counts());
    }

    public function testIgnoringAndTheSubjectsOfAnotherTypeStay(): void
    {
        $this->follow('ann', 'member', 'bob', FollowLevel::Ignoring);
        $this->follow('ann', 'thread', 'bob');
        $this->stage->blocks->block('bob', 'ann');

        self::assertSame(['follows' => 0, 'mutuals' => 0, 'requests' => 0], $this->sever()());
        self::assertSame([2, 0, 0], $this->counts());
    }

    public function testNoLinkIsSkippedWhenThoseOfThePageBeforeDisappear(): void
    {
        foreach (['b1', 'b2', 'b3', 'b4', 'b5'] as $other) {
            $this->link('ann', $other);
            $this->stage->mutuals()->request($other, 'zoe');
            $this->stage->blocks->block('ann', $other);
            $this->stage->blocks->block('zoe', $other);
        }

        $this->follow('b3', 'member', 'b1');

        $severed = ['follows' => 10, 'mutuals' => 5, 'requests' => 5];

        foreach ([1, 2, 5] as $pageSize) {
            self::assertSame($severed, $this->sever($pageSize)(true), 'Pages of '.$pageSize);
        }

        self::assertSame($severed, $this->sever(2)());
        self::assertSame([1, 0, 0], $this->counts());
    }

    public function testTheMembersAreTheSubjectsOfTheTypeTheApplicationNames(): void
    {
        $this->follow('ann', 'person', 'bob');
        $this->follow('ann', 'member', 'bob');
        $this->stage->blocks->block('bob', 'ann');

        self::assertSame(1, $this->sever(memberType: 'person')()['follows']);
        self::assertNull($this->stage->follows->find('ann', Stage::subject('person', 'bob')));
        self::assertInstanceOf(Follow::class, $this->stage->follows->find('ann', Stage::subject('member', 'bob')));
    }

    /**
     * Two members who follow each other in a mutual relationship.
     */
    private function link(string $one, string $other): void
    {
        $this->stage->mutuals()->request($one, $other);
        $this->stage->mutuals()->request($other, $one);
    }

    private function follow(string $member, string $type, string $id, FollowLevel $level = FollowLevel::Watching): void
    {
        $this->stage->follows->save(new Follow($member, Stage::subject($type, $id), $level, new EventPreferences(), new DateTimeImmutable('2026-11-01 UTC')));
    }

    /**
     * @param positive-int $pageSize
     */
    private function sever(int $pageSize = 500, string $memberType = 'member'): SeverBlocked
    {
        return new SeverBlocked(new DbalMemberLinks($this->stage->connection, $pageSize), $this->stage->follows, $this->stage->mutuals, $this->stage->requests, $this->stage->interactions, $memberType);
    }

    /**
     * @param array<string, bool> $input
     */
    private function severed(array $input = []): string
    {
        $application = new Application();
        $application->addCommand(new SeverBlockedCommand($this->sever()));

        $tester = new CommandTester($application->find('phil:follow:sever-blocked'));
        self::assertSame(0, $tester->execute($input));

        return $tester->getDisplay(true);
    }

    /**
     * @return array{int, int, int} the follows, the relationships and the requests kept
     */
    private function counts(): array
    {
        return [
            $this->stage->number('SELECT COUNT(*) FROM phil_follows'),
            $this->stage->number('SELECT COUNT(*) FROM phil_follow_mutuals'),
            $this->stage->number('SELECT COUNT(*) FROM phil_follow_requests'),
        ];
    }
}
