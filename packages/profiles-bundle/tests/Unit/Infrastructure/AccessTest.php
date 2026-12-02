<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Tests\Unit\Infrastructure;

use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Access\UserBlocksProfileAccess;
use Phil\UserBlocks\InMemoryUserBlocksStore;
use Phil\UserBlocks\UserBlocks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OpenProfileAccess::class)]
#[CoversClass(UserBlocksProfileAccess::class)]
final class AccessTest extends TestCase
{
    public function testTheOpenAccessKeepsNothing(): void
    {
        self::assertFalse(new OpenProfileAccess()->hides('ana', Viewer::member('bo')));
        self::assertFalse(new OpenProfileAccess()->hides('ana', Viewer::visitor()));
    }

    public function testABlockKeepsTheProfile(): void
    {
        $clock = new MockClock('2026-12-02 10:00:00');
        $userBlocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);
        $userBlocks->block('ana', 'blocked', $clock->now()->modify('+1 hour'));
        $userBlocks->ignore('ana', 'ignored');
        $userBlocks->mute('ana', 'muted');
        $userBlocks->block('bo', 'ana');

        $access = new UserBlocksProfileAccess($userBlocks);

        self::assertTrue($access->hides('ana', Viewer::member('blocked')));
        self::assertFalse($access->hides('ana', Viewer::member('ignored')));
        self::assertFalse($access->hides('ana', Viewer::member('muted')));
        self::assertFalse($access->hides('ana', Viewer::member('other')));
        self::assertFalse($access->hides('ana', Viewer::visitor()));
        self::assertFalse($access->hides('blocked', Viewer::member('ana')));

        $clock->sleep(3601);
        self::assertFalse($access->hides('ana', Viewer::member('blocked')));
    }
}
