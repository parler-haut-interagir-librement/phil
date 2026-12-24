<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Tests\Unit\Domain;

use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Identifier;
use Phil\RoadmapBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Identifier::class)]
#[CoversClass(InvalidRoadmapItem::class)]
final class IdentifierTest extends TestCase
{
    use AssertsThrown;

    public function testTheValuesKept(): void
    {
        self::assertSame('member-1', Identifier::member('member-1'));
        self::assertSame(str_repeat('é', 95), Identifier::member(str_repeat('é', 95)));
        self::assertSame(str_repeat('a', 191), Identifier::member(str_repeat('a', 191)));
        self::assertSame('€uro', Identifier::member('€uro'));
        self::assertSame('€€€', Identifier::title('€€€'));
        self::assertSame("€\n€", Identifier::text("€\n€", 'A text'));
        self::assertSame('01JKA00000000000000000000A', Identifier::id('01JKA00000000000000000000A', 'item'));
        self::assertSame('a', Identifier::board('a'));
        self::assertSame('Product.2_x:y/z-'.str_repeat('a', 175), Identifier::board('Product.2_x:y/z-'.str_repeat('a', 175)));
        self::assertSame('Dar', Identifier::title(' Dar '));
        self::assertSame(str_repeat('é', 150), Identifier::title(str_repeat('é', 150)));
        self::assertSame('2.4', Identifier::release(' 2.4 '));
        self::assertSame(str_repeat('v', 64), Identifier::release(str_repeat('v', 64)));
        self::assertSame("One\n\ttwo", Identifier::text("  One\r\n\ttwo  ", 'A text'));
        self::assertSame(str_repeat('é', 5000), Identifier::text(str_repeat('é', 5000), 'A text'));
        self::assertSame('https://example.com/releases/2.4?x=1#notes', Identifier::url('https://example.com/releases/2.4?x=1#notes'));
        self::assertSame('https://example.com/', Identifier::url('HTTPS://Example.com:443'));
        self::assertSame('https://e.com/'.str_repeat('a', 2034), Identifier::url('https://e.com/'.str_repeat('a', 2034)));
        self::assertTrue($this->paged(1, 0));
        self::assertTrue($this->paged(200, 10));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a control character' => ["a\nb"];
        yield 'an email address' => ['ana@example.com'];
    }

    #[DataProvider('badMembers')]
    public function testABadMember(string $member): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'A member is a stable identifier of 1 to 191 bytes of printable UTF-8, never an email address.', static fn (): string => Identifier::member($member));
    }

    public function testABadIdentifier(): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'The idea identifier is a ULID of 26 characters; "01JKA00000000000000000000a" is not.', static fn (): string => Identifier::id('01JKA00000000000000000000a', 'idea'));
    }

    public function testALongBadIdentifierIsCut(): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'The item identifier is a ULID of 26 characters; "'.str_repeat('é', 40).'" is not.', static fn (): string => Identifier::id(str_repeat('é', 41), 'item'));
    }

    public function testAnIdentifierWithALineAfter(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        Identifier::id("01JKA00000000000000000000A\n", 'item');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBoards(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['a b'];
        yield 'starts with a dot' => ['.a'];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'a line after' => ["a\n"];
    }

    #[DataProvider('badBoards')]
    public function testABadBoard(string $board): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'A board key is 1 to 191 letters, digits, ".", "_", ":", "/" or "-", starting with a letter or a digit.', static fn (): string => Identifier::board($board));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTitles(): iterable
    {
        yield 'too short' => ['  ab  '];
        yield 'two letters of four bytes' => ['éé'];
        yield 'too long' => [str_repeat('a', 151)];
        yield 'two lines' => ["Dark\nmode"];
        yield 'not UTF-8' => ["Dark \xFF"];
    }

    #[DataProvider('badTitles')]
    public function testABadTitle(string $title): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'An item title is 3 to 150 characters of printable UTF-8 on one line.', static fn (): string => Identifier::title($title));
    }

    public function testABadRelease(): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'A release is 1 to 64 characters of printable UTF-8 on one line.', static fn (): string => Identifier::release(str_repeat('v', 65)));
    }

    public function testABlankRelease(): void
    {
        $this->expectException(InvalidRoadmapItem::class);
        Identifier::release('  ');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTexts(): iterable
    {
        yield 'blank' => [" \n "];
        yield 'too long' => [str_repeat('a', 5001)];
        yield 'not UTF-8' => ["\xFF"];
        yield 'a control character' => ["a\x07b"];
        yield 'a lone carriage return' => ["a\rb"];
    }

    #[DataProvider('badTexts')]
    public function testABadText(string $text): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'A reason is 1 to 5000 characters of UTF-8, without control characters but line breaks and tabs.', static fn (): string => Identifier::text($text, 'A reason'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badUrls(): iterable
    {
        yield 'plain HTTP' => ['http://example.com'];
        yield 'no scheme' => ['example.com/releases'];
        yield 'no host' => ['https:///releases'];
        yield 'credentials' => ['https://ana@example.com'];
        yield 'a password' => ['https://:secret@example.com'];
        yield 'an IP address' => ['https://192.0.2.1/'];
        yield 'localhost' => ['https://localhost/'];
        yield 'unparsable' => ['https://:80'];
        yield 'too long' => ['https://e.com/'.str_repeat('a', 2035)];
        yield 'javascript' => ['javascript:alert(1)'];
    }

    #[DataProvider('badUrls')]
    public function testABadUrl(string $url): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'The address of release notes is an HTTPS URL that names a host, without credentials, of 2048 characters at most.', static fn (): string => Identifier::url($url));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function badPages(): iterable
    {
        yield 'no row' => [0, 0];
        yield 'too many rows' => [201, 0];
        yield 'a negative offset' => [10, -1];
    }

    #[DataProvider('badPages')]
    public function testABadPage(int $limit, int $offset): void
    {
        self::assertThrown(InvalidRoadmapItem::class, 'A listing returns 1 to 200 rows from an offset of 0 or more.', static fn () => Identifier::page($limit, $offset));
    }

    private function paged(int $limit, int $offset): bool
    {
        Identifier::page($limit, $offset);

        return true;
    }
}
