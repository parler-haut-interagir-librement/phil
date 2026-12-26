<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\CuratedListsBundle\Application\Link;
use Phil\CuratedListsBundle\Application\MemberCard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the application gives the pages: addresses and names, refused at the door.
 */
#[CoversClass(Link::class)]
#[CoversClass(MemberCard::class)]
final class ValuesTest extends TestCase
{
    #[DataProvider('links')]
    public function testAnAddressTheBrowserMayFollow(string $url): void
    {
        self::assertSame($url, Link::check($url));
        self::assertSame($url, new MemberCard('Ada', $url)->url);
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
        yield 'a control character' => ["/members/\0ada"];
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
}
