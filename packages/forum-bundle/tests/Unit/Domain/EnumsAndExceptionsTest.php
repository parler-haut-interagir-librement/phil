<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Domain;

use Phil\ForumBundle\Domain\Enum\ForumAction;
use Phil\ForumBundle\Domain\Enum\PostSort;
use Phil\ForumBundle\Domain\Enum\ThreadSort;
use Phil\ForumBundle\Domain\Enum\TimerAction;
use Phil\ForumBundle\Domain\Enum\Visibility;
use Phil\ForumBundle\Domain\Exception\ActionNotAllowed;
use Phil\ForumBundle\Domain\Exception\ForumExceptionInterface;
use Phil\ForumBundle\Domain\Exception\ForumNotFound;
use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Exception\ModerationRefused;
use Phil\ForumBundle\Domain\Exception\PostingRefused;
use Phil\ForumBundle\Domain\Exception\PostNotFound;
use Phil\ForumBundle\Domain\Exception\ThreadNotFound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(ForumNotFound::class)]
#[CoversClass(InvalidForum::class)]
#[CoversClass(ModerationRefused::class)]
#[CoversClass(PostingRefused::class)]
#[CoversClass(PostNotFound::class)]
#[CoversClass(ThreadNotFound::class)]
final class EnumsAndExceptionsTest extends TestCase
{
    public function testTheValuesTheChangelogReports(): void
    {
        self::assertSame(['read', 'start_thread', 'reply', 'vote'], array_column(ForumAction::cases(), 'value'));
        self::assertSame(['latest', 'new', 'top', 'hot'], array_column(ThreadSort::cases(), 'value'));
        self::assertSame(['oldest', 'newest', 'votes'], array_column(PostSort::cases(), 'value'));
        self::assertSame(['visible', 'hidden'], array_column(Visibility::cases(), 'value'));
        self::assertSame(['close', 'open', 'archive', 'unpin'], array_column(TimerAction::cases(), 'value'));
    }

    public function testTheExceptions(): void
    {
        foreach ([ActionNotAllowed::because('a'), InvalidForum::because('a'), ModerationRefused::because('a'), PostingRefused::because('a')] as $exception) {
            self::assertInstanceOf(ForumExceptionInterface::class, $exception);
            self::assertSame('a', $exception->getMessage());
        }

        self::assertSame('No forum "course".', ForumNotFound::of('course')->getMessage());
        self::assertSame('No thread "'.str_repeat('x', 40).'".', ThreadNotFound::of(str_repeat('x', 50))->getMessage());
        self::assertSame('No post "?".', PostNotFound::of("\xFF")->getMessage());
        self::assertSame('No forum "'.str_repeat('é', 40).'".', ForumNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No thread "'.str_repeat('é', 40).'".', ThreadNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No post "'.str_repeat('é', 40).'".', PostNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No thread "abc".', ThreadNotFound::of('abc')->getMessage());
        self::assertSame('No post "abc".', PostNotFound::of('abc')->getMessage());
        self::assertInstanceOf(ForumExceptionInterface::class, PostNotFound::of('x'));
        self::assertNull(PostingRefused::because('a')->retryAfter);
        self::assertSame(30, PostingRefused::wait('w', 30)->retryAfter);
        self::assertSame(1, PostingRefused::wait('w', 0)->retryAfter);
        self::assertSame('w', PostingRefused::wait('w', 0)->getMessage());
    }
}
