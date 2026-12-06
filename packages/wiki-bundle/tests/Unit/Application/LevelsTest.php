<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Levels::class)]
final class LevelsTest extends TestCase
{
    use AssertsThrown;

    public function testTheNamesOfTheDepths(): void
    {
        $levels = new Levels(['book', 'chapter'], 3);
        $page = new Page('01JKP00000000000000000000A', 'w', 'Title', new DateTimeImmutable());

        self::assertSame('book', $levels->nameOf($page));
        $page->place(null, 1, 0);
        self::assertSame('chapter', $levels->nameOf($page));
        $page->place(null, 2, 0);
        self::assertNull($levels->nameOf($page));
    }

    public function testTheDepthsAllowed(): void
    {
        $levels = new Levels([], 2);

        self::assertFalse($levels->allows(-1));
        self::assertTrue($levels->allows(0));
        self::assertTrue($levels->allows(2));
        self::assertFalse($levels->allows(3));
        self::assertSame(8, new Levels()->maxDepth);
        self::assertSame([], new Levels()->names);
        self::assertTrue(new Levels([], 0)->allows(0));
        self::assertTrue(new Levels([], 32)->allows(32));
        self::assertCount(3, new Levels(['a', 'b', 'c'], 2)->names);
    }

    public function testBadLevels(): void
    {
        self::assertThrown(InvalidWiki::class, 'The most depth of a wiki is 0 to 32.', static fn (): Levels => new Levels([], -1));
        self::assertThrown(InvalidWiki::class, 'The most depth of a wiki is 0 to 32.', static fn (): Levels => new Levels([], 33));
        self::assertThrown(InvalidWiki::class, 'The level names are a list of non-empty names', static fn (): Levels => new Levels(['a', 'b', 'c'], 1));
        self::assertThrown(InvalidWiki::class, 'The level names are a list of non-empty names', static fn (): Levels => new Levels(['a', ' '], 3));
    }
}
