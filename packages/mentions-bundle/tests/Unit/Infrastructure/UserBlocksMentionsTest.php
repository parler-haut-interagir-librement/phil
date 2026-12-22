<?php

declare(strict_types=1);

namespace Phil\MentionsBundle\Tests\Unit\Infrastructure;

use Phil\MentionsBundle\Application\AllMentions;
use Phil\MentionsBundle\Application\Member;
use Phil\MentionsBundle\Application\MentionLimits;
use Phil\MentionsBundle\Application\MentionRecorder;
use Phil\MentionsBundle\Domain\ValueObject\Mention;
use Phil\MentionsBundle\Infrastructure\Memory\InMemoryMentionRepository;
use Phil\MentionsBundle\Infrastructure\UserBlocks\UserBlocksMentions;
use Phil\MentionsBundle\Tests\Unit\Fixture\Directory;
use Phil\MentionsBundle\Tests\Unit\Fixture\Events;
use Phil\Resource\ResourceReference;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(UserBlocksMentions::class)]
#[CoversClass(AllMentions::class)]
#[CoversClass(MentionRecorder::class)]
final class UserBlocksMentionsTest extends TestCase
{
    private UserBlocks $blocks;

    private Events $events;

    private MentionRecorder $recorder;

    protected function setUp(): void
    {
        $clock = new MockClock('2026-12-22 10:00:00 UTC');
        $this->blocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);
        $this->events = new Events();
        $this->recorder = new MentionRecorder(new InMemoryMentionRepository(), new Directory(), $clock, new MentionLimits(), $this->events, interactions: new UserBlocksMentions($this->blocks));
    }

    public function testAnAuthorDoesNotMentionAMemberWhoBlocksThemOrWhomTheyBlock(): void
    {
        $this->blocks->block('9', '1');
        $this->blocks->block('2', '9');

        $changes = $this->recorder->record($this->comment(), $this->author(), [Mention::ofHandle('ada', 0), Mention::ofHandle('bob', 5), Mention::ofHandle('chloé', 10)]);

        self::assertSame(['user:3'], array_map(static fn (Member $member): string => $member->reference->toString(), $changes->added));
        self::assertCount(1, $this->events->dispatched);
    }

    public function testAMuteOrAnIgnoreLetsTheMentionThrough(): void
    {
        $this->blocks->mute('1', '9');
        $this->blocks->ignore('2', '9');

        self::assertCount(2, $this->recorder->record($this->comment(), $this->author(), [Mention::ofHandle('ada', 0), Mention::ofHandle('bob', 5)])->added);
    }

    public function testWithoutBlocksEveryMemberMayBeMentioned(): void
    {
        self::assertTrue(new AllMentions()->mayMention($this->author(), ResourceReference::of('user', '1')));
    }

    private function comment(): ResourceReference
    {
        return ResourceReference::of('comment', '7');
    }

    private function author(): ResourceReference
    {
        return ResourceReference::of('user', '9');
    }
}
