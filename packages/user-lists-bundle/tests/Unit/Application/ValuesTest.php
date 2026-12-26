<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\UserListsBundle\Application\Contract\FollowedMembersInterface;
use Phil\UserListsBundle\Application\FollowedPolicy;
use Phil\UserListsBundle\Application\Link;
use Phil\UserListsBundle\Application\ListFeedItem;
use Phil\UserListsBundle\Application\ListFeedPage;
use Phil\UserListsBundle\Application\ListFeedQuery;
use Phil\UserListsBundle\Application\MemberCard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the application gives the pages: addresses, names, items and cursors, refused at the door.
 */
#[CoversClass(FollowedPolicy::class)]
#[CoversClass(Link::class)]
#[CoversClass(ListFeedItem::class)]
#[CoversClass(ListFeedPage::class)]
#[CoversClass(ListFeedQuery::class)]
#[CoversClass(MemberCard::class)]
final class ValuesTest extends TestCase
{
    #[DataProvider('links')]
    public function testAnAddressTheBrowserMayFollow(string $url): void
    {
        self::assertSame($url, Link::check($url));
        self::assertSame($url, new MemberCard('Ada', $url)->url);
        self::assertSame($url, new ListFeedItem('ada', $url, 'Post', new DateTimeImmutable('2026-12-26'))->url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function links(): iterable
    {
        yield 'the root' => ['/'];
        yield 'a path' => ['/members/ada?tab=lists#top'];
        yield 'accents' => ['/membres/zoé'];
        yield 'https' => ['https://example.com/ada'];
        yield 'http in capitals' => ['HTTP://example.com/'];
    }

    #[DataProvider('wrongLinks')]
    public function testAnAddressRefused(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains("A link of the lists' pages is a path of the site");

        Link::check($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongLinks(): iterable
    {
        yield 'empty' => [''];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/html,hello'];
        yield 'another host' => ['//evil.example'];
        yield 'another host by a backslash' => ['/\\evil.example'];
        yield 'a backslash further' => ['/members\\ada'];
        yield 'relative' => ['members/ada'];
        yield 'a scheme inside' => ['x https://example.com'];
        yield 'a space' => ['/members/ada lovelace'];
        yield 'a line break at the end' => ["/members/ada\n"];
        yield 'a tab' => ["/\t/evil.example"];
        yield 'invalid UTF-8' => ["/members/\xFF"];
    }

    public function testAMemberMayHaveNoProfile(): void
    {
        self::assertNull(new MemberCard('Ada')->url);
    }

    public function testANameIsNotEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The name of a member is not empty.');

        new MemberCard(" \n");
    }

    public function testATitleIsNotEmpty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The title of an item is the text of its link');

        new ListFeedItem('ada', '/posts/1', ' ', new DateTimeImmutable('2026-12-26'));
    }

    #[DataProvider('cursors')]
    public function testACursorGivenIsOneTaken(string $cursor): void
    {
        self::assertTrue(ListFeedQuery::takes($cursor));
        self::assertSame($cursor, new ListFeedPage([], $cursor)->next);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function cursors(): iterable
    {
        yield 'zero' => ['0'];
        yield 'accents and a space' => ['après 42'];
        yield 'the longest' => [str_repeat('a', 255)];
    }

    #[DataProvider('wrongCursors')]
    public function testACursorRefused(string $cursor): void
    {
        self::assertFalse(ListFeedQuery::takes($cursor));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The cursor of the next page is 1 to 255 bytes');

        new ListFeedPage([], $cursor);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongCursors(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'too long in bytes' => [str_repeat('é', 128)];
        yield 'a control character' => ["a\0b"];
        yield 'a line break at the end' => ["a\n"];
        yield 'invalid UTF-8' => ["\xFF"];
    }

    public function testOnlyWhomTheOwnerFollows(): void
    {
        $followed = self::createStub(FollowedMembersInterface::class);
        $followed->method('follows')->willReturnCallback(static fn (string $follower, string $member): bool => ['ada', 'bob'] === [$follower, $member]);
        $policy = new FollowedPolicy($followed);

        self::assertTrue($policy->mayAdd('ada', 'bob'));
        self::assertFalse($policy->mayAdd('bob', 'ada'));
    }
}
