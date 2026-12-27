<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Tests\Unit\Domain;

use Phil\ForumBundle\Domain\Exception\InvalidForum;
use Phil\ForumBundle\Domain\Identifier;
use Phil\ForumBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testMembers(): void
    {
        self::assertSame('ana', Identifier::member('ana'));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        self::assertSame('Zoë', Identifier::member('Zoë'));
        self::assertSame('日本€', Identifier::member('日本€'));

        foreach (['', '   ', str_repeat('a', 192), 'a@b.c', "a\tb", "\xFF"] as $member) {
            self::assertThrown(InvalidForum::class, 'A member is a stable identifier of 1 to 191 bytes', static fn (): string => Identifier::member($member));
        }
    }

    public function testAMemberNeverEndsWithASpace(): void
    {
        self::assertSame(' ann b', Identifier::member(' ann b'));
        self::assertThrown(InvalidForum::class, 'The identifier of a member never ends with a space.', static fn (): string => Identifier::member('ann '));
    }

    public function testIdentifiers(): void
    {
        self::assertSame('01JKT00000000000000000000A', Identifier::id('01JKT00000000000000000000A', 'thread'));
        self::assertThrown(InvalidForum::class, 'The thread identifier is a ULID of 26 characters; "01jkt00000000000000000000a" is not.', static fn (): string => Identifier::id('01jkt00000000000000000000a', 'thread'));
        self::assertThrown(InvalidForum::class, 'The post identifier', static fn (): string => Identifier::id('01JKT00000000000000000000A ', 'post'));
        self::assertThrown(InvalidForum::class, '"'.str_repeat('X', 40).'" is not', static fn (): string => Identifier::id(str_repeat('X', 50), 'post'));
        self::assertThrown(InvalidForum::class, 'is a ULID', static fn (): string => Identifier::id('01JKT0000000000000000000IL', 'post'));
        self::assertThrown(InvalidForum::class, '"'.str_repeat('é', 40).'" is not', static fn (): string => Identifier::id(str_repeat('é', 50), 'post'));
    }

    public function testForumKeys(): void
    {
        self::assertSame('course:42/week-1.a_b', Identifier::forum('course:42/week-1.a_b'));
        self::assertSame(str_repeat('a', 191), Identifier::forum(str_repeat('a', 191)));

        foreach (['', '-a', str_repeat('a', 192), 'a b', "a\n"] as $key) {
            self::assertThrown(InvalidForum::class, 'A forum key is 1 to 191 letters', static fn (): string => Identifier::forum($key));
        }
    }

    public function testTitles(): void
    {
        self::assertSame('Abc', Identifier::title('  Abc  '));
        self::assertSame(str_repeat('é', 150), Identifier::title(str_repeat('é', 150)));
        self::assertSame('日本語', Identifier::title('日本語'));
        self::assertSame('A', Identifier::forumTitle('A'));
        self::assertSame(str_repeat('é', 100), Identifier::forumTitle(str_repeat('é', 100)));

        foreach (['Ab', 'éé', str_repeat('a', 151), "Two\nlines", "\xFF\xFE\xFD"] as $title) {
            self::assertThrown(InvalidForum::class, 'A thread title is 3 to 150 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title($title));
        }

        self::assertThrown(InvalidForum::class, 'A forum title is 1 to 100 characters', static fn (): string => Identifier::forumTitle(' '));
        self::assertThrown(InvalidForum::class, 'A forum title is 1 to 100 characters', static fn (): string => Identifier::forumTitle(str_repeat('a', 101)));
    }

    public function testTexts(): void
    {
        self::assertSame("Line one\nLine\ttwo", Identifier::body("  Line one\r\nLine\ttwo  "));
        self::assertSame(str_repeat('é', 50_000), Identifier::body(str_repeat('é', 50_000)));
        self::assertSame('日本語 €', Identifier::body('日本語 €'));
        self::assertNull(Identifier::optionalBody(null));
        self::assertNull(Identifier::optionalBody(" \n "));
        self::assertSame('Text', Identifier::optionalBody(' Text '));
        self::assertNull(Identifier::description(''));
        self::assertSame(str_repeat('a', 500), Identifier::description(str_repeat('a', 500)));

        self::assertThrown(InvalidForum::class, 'A body is not empty.', static fn (): string => Identifier::body('  '));
        self::assertThrown(InvalidForum::class, 'A body is up to 50000 characters of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::body(str_repeat('a', 50_001)));
        self::assertThrown(InvalidForum::class, 'without control characters', static fn (): string => Identifier::body("Bell\x07"));
        self::assertThrown(InvalidForum::class, 'without control characters', static fn (): string => Identifier::body("\xFF"));
        self::assertThrown(InvalidForum::class, 'A description is up to 500 characters', static fn (): ?string => Identifier::description(str_repeat('a', 501)));
    }

    public function testLinks(): void
    {
        self::assertNull(Identifier::link(null));
        self::assertNull(Identifier::link('  '));
        self::assertSame('https://xn--caf-dma.example/menu', Identifier::link(' https://CAFÉ.example:443/menu '));
        $long = 'https://example.org/'.str_repeat('a', 2048 - 20);
        self::assertSame($long, Identifier::link($long));

        foreach (['ftp://example.org/', 'example.org', 'https://', 'javascript:alert(1)', 'http://localhost/', $long.'a'] as $link) {
            self::assertThrown(InvalidForum::class, 'A link is an absolute http or https address of up to 2048 bytes.', static fn (): ?string => Identifier::link($link));
        }
    }

    public function testALinkTooLongOnceNormalised(): void
    {
        self::assertThrown(InvalidForum::class, 'up to 2048 bytes', static fn (): ?string => Identifier::link('https://example.org/'.str_repeat('é', 1000)));
    }

    public function testTags(): void
    {
        self::assertSame('a', Identifier::tag('a'));
        self::assertSame('9-lives', Identifier::tag('9-lives'));
        self::assertSame(str_repeat('a', 32), Identifier::tag(str_repeat('a', 32)));
        self::assertSame(['b', 'a'], Identifier::tags(['b', 'a', 'b'], 2));
        self::assertSame([], Identifier::tags([], 0));

        foreach (['', '-a', 'A', 'a b', str_repeat('a', 33)] as $tag) {
            self::assertThrown(InvalidForum::class, 'A tag is 1 to 32 lowercase letters, digits or "-", starting with a letter or a digit.', static fn (): string => Identifier::tag($tag));
        }

        self::assertThrown(InvalidForum::class, 'At most 2 tags.', static fn (): array => Identifier::tags(['a', 'b', 'c'], 2));
        self::assertThrown(InvalidForum::class, 'A tag is', static fn (): array => Identifier::tags([42], 2));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function badPages(): iterable
    {
        yield 'no row' => [0, 0];
        yield 'too many' => [201, 0];
        yield 'negative offset' => [10, -1];
    }

    #[DataProvider('badPages')]
    public function testPages(int $limit, int $offset): void
    {
        Identifier::page(1, 0);
        Identifier::page(200, 5);
        self::assertThrown(InvalidForum::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
    }
}
