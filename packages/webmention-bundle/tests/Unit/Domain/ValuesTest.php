<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Domain;

use Phil\WebmentionBundle\Domain\Exception\MentionRefused;
use Phil\WebmentionBundle\Domain\Exception\UnreadablePage;
use Phil\WebmentionBundle\Domain\Exception\WebmentionException;
use Phil\WebmentionBundle\Domain\MentionKind;
use Phil\WebmentionBundle\Domain\MentionStatus;
use Phil\WebmentionBundle\Domain\ValueObject\Author;
use Phil\WebmentionBundle\Domain\ValueObject\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Author::class)]
#[CoversClass(Text::class)]
#[CoversClass(MentionKind::class)]
#[CoversClass(MentionStatus::class)]
#[CoversClass(MentionRefused::class)]
final class ValuesTest extends TestCase
{
    public function testAnAuthorHasANameAndAPublicAddress(): void
    {
        $author = Author::of("  Ada\n Lovelace ", 'https://Source.example/ada');

        self::assertSame(['name' => 'Ada Lovelace', 'url' => 'https://source.example/ada'], $author?->toArray());
    }

    public function testAnAuthorWithoutNameNorPublicAddressIsNone(): void
    {
        self::assertNull(Author::of('  ', null));
        self::assertNull(Author::of('', 'http://10.0.0.1/'));
        self::assertSame(['name' => 'Ada', 'url' => null], Author::of('Ada', 'http://localhost/')?->toArray());
        self::assertSame(['name' => '', 'url' => 'https://source.example/'], Author::of('', 'https://source.example/')?->toArray());
    }

    public function testAnAuthorsNameIsCut(): void
    {
        self::assertSame(str_repeat('a', Author::MAX_NAME), Author::of(str_repeat('a', 150), null)?->name);
    }

    #[TestWith(["a\tb\n\nc", 'a b c'])]
    #[TestWith(["\u{00A0}a\u{2028}b\u{2029}", 'a b'])]
    #[TestWith(["a\u{0000}b\u{200B}c\u{202E}d", 'abcd'])]
    #[TestWith(["a\xFFb", 'a?b'])]
    #[TestWith(['  été  ', 'été'])]
    public function testTextIsMadeSafe(string $text, string $safe): void
    {
        self::assertSame($safe, Text::line($text, 100));
    }

    public function testTextIsCutByCharacters(): void
    {
        self::assertSame('éé', Text::line('ééé', 2));
        self::assertSame('a', Text::line('a b', 2));
        self::assertSame('a', Text::line(' a', 1));
    }

    public function testTheKindOfAClass(): void
    {
        self::assertSame(MentionKind::Reply, MentionKind::ofClass('u-in-reply-to'));
        self::assertSame(MentionKind::Like, MentionKind::ofClass('u-like-of'));
        self::assertSame(MentionKind::Repost, MentionKind::ofClass('u-repost-of'));
        self::assertSame(MentionKind::Bookmark, MentionKind::ofClass('u-bookmark-of'));
        self::assertNull(MentionKind::ofClass('u-url'));
    }

    public function testOnlyAnApprovedMentionIsShown(): void
    {
        $shown = array_filter(MentionStatus::cases(), static fn (MentionStatus $status): bool => $status->isShown());
        $decided = array_filter(MentionStatus::cases(), static fn (MentionStatus $status): bool => $status->isDecided());

        self::assertSame([MentionStatus::Approved], array_values($shown));
        self::assertSame([MentionStatus::Approved, MentionStatus::Refused], array_values($decided));
    }

    public function testOnlyARejectedOrGoneMentionIsDiscarded(): void
    {
        $discarded = array_filter(MentionStatus::cases(), static fn (MentionStatus $status): bool => $status->isDiscarded());

        self::assertSame([MentionStatus::Rejected, MentionStatus::Gone], array_values($discarded));
    }

    public function testTheReasonsOfARefusal(): void
    {
        self::assertSame('The parameter "source" is missing.', MentionRefused::missing('source')->getMessage());
        self::assertSame('The target is not a public http or https address.', MentionRefused::invalidUrl('target')->getMessage());
        self::assertSame('The source and the target are the same address.', MentionRefused::sameAddress()->getMessage());
        self::assertSame('The target is not a page of this site that accepts mentions.', MentionRefused::unknownTarget()->getMessage());
        self::assertSame('Too many mentions are waiting to be verified; try again later.', MentionRefused::queueFull()->getMessage());
        self::assertTrue(MentionRefused::queueFull()->tooMany);
        self::assertFalse(MentionRefused::sameAddress()->tooMany);
        self::assertInstanceOf(WebmentionException::class, MentionRefused::sameAddress());
        self::assertSame('The page would take too much memory or time to read.', UnreadablePage::tooCostly()->getMessage());
    }
}
