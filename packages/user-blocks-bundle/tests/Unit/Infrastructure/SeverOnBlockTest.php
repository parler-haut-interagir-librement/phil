<?php

declare(strict_types=1);

namespace Phil\UserBlocksBundle\Tests\Unit\Infrastructure;

use Phil\UserBlocks\Event\RestrictionAdded;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\TargetKind;
use Phil\UserBlocksBundle\Application\Contract\SeversOnBlockInterface;
use Phil\UserBlocksBundle\Infrastructure\EventListener\SeverOnBlock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SeverOnBlock::class)]
final class SeverOnBlockTest extends TestCase
{
    public function testOnlyABlockOfAMemberSeversAndEveryFeatureIsAsked(): void
    {
        $follows = $this->severer();
        $invitations = $this->severer();
        $listener = new SeverOnBlock([$follows, $invitations]);

        $listener(new RestrictionAdded('member-1', TargetKind::Member, 'member-2', RestrictionLevel::Mute));
        $listener(new RestrictionAdded('member-1', TargetKind::Member, 'member-2', RestrictionLevel::Ignore));
        $listener(new RestrictionAdded('member-1', TargetKind::Group, 'trolls', RestrictionLevel::Block));
        $listener(new RestrictionAdded('member-1', TargetKind::Member, 'member-2', RestrictionLevel::Block));

        self::assertSame([['member-1', 'member-2']], $follows->severed);
        self::assertSame([['member-1', 'member-2']], $invitations->severed);
    }

    /**
     * @return SeversOnBlockInterface&object{severed: list<array{string, string}>}
     */
    private function severer(): SeversOnBlockInterface
    {
        return new class implements SeversOnBlockInterface {
            /** @var list<array{string, string}> */
            public array $severed = [];

            public function sever(string $blocker, string $blocked): void
            {
                $this->severed[] = [$blocker, $blocked];
            }
        };
    }
}
