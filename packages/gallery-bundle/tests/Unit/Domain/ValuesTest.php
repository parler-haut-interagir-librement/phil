<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Domain;

use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Values;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Values::class)]
#[CoversClass(InvalidGallery::class)]
final class ValuesTest extends TestCase
{
    public function testAnIdentifierIsALowerCaseUuid(): void
    {
        self::assertSame('0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d', Values::id('0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d', 'album'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notIdentifiers(): iterable
    {
        yield 'upper case' => ['0192F3C4-1D2E-7A3B-8C4D-5E6F7A8B9C0D'];
        yield 'a line break after' => ["0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d\n"];
        yield 'a prefix' => ['x0192f3c4-1d2e-7a3b-8c4d-5e6f7a8b9c0d'];
        yield 'empty' => [''];
    }

    #[DataProvider('notIdentifiers')]
    public function testAnIdentifierIsRefused(string $id): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('The photo identifier is a lower-case UUID;');

        Values::id($id, 'photo');
    }

    public function testARefusedIdentifierIsQuotedShort(): void
    {
        try {
            Values::id(str_repeat('a', 50), 'album');
            self::fail('A long identifier is refused.');
        } catch (InvalidGallery $invalidGallery) {
            self::assertSame(\sprintf('The album identifier is a lower-case UUID; "%s" is not.', str_repeat('a', 40)), $invalidGallery->getMessage());
        }
    }

    public function testARefusedIdentifierIsQuotedByCharacters(): void
    {
        try {
            Values::id('x'.str_repeat('é', 50), 'album');
            self::fail('An identifier that is no UUID is refused.');
        } catch (InvalidGallery $invalidGallery) {
            self::assertSame(\sprintf('The album identifier is a lower-case UUID; "x%s" is not.', str_repeat('é', 39)), $invalidGallery->getMessage());
        }
    }

    public function testTextsAreCountedInCharacters(): void
    {
        // The second byte of "ā" is a control character of Latin-1: only a pattern read as UTF-8 lets it through.
        self::assertSame('ā-42', Values::member('ā-42'));
        self::assertSame(str_repeat('ā', Values::MAX_TITLE_LENGTH), Values::title(str_repeat('ā', Values::MAX_TITLE_LENGTH)));
        self::assertSame(str_repeat('ā', Values::MAX_DESCRIPTION_LENGTH), Values::description(str_repeat('ā', Values::MAX_DESCRIPTION_LENGTH)));
    }

    public function testAMember(): void
    {
        self::assertSame('member-42', Values::member('member-42'));
        self::assertSame(str_repeat('é', 95), Values::member(str_repeat('é', 95)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notMembers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'an email address' => ['ana@example.com'];
        yield 'a space' => ['ana lee'];
        yield 'a control character' => ["ana\u{7}"];
        yield 'too long' => [str_repeat('a', Values::MAX_MEMBER_LENGTH + 1)];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('notMembers')]
    public function testAMemberIsRefused(string $member): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A member is a stable identifier of 1 to 190 bytes');

        Values::member($member);
    }

    public function testAMemberAtItsLongest(): void
    {
        self::assertSame(str_repeat('a', Values::MAX_MEMBER_LENGTH), Values::member(str_repeat('a', Values::MAX_MEMBER_LENGTH)));
    }

    public function testAnEvent(): void
    {
        self::assertSame('event:42', Values::event('event:42'));
        self::assertSame(str_repeat('e', Values::MAX_EVENT_LENGTH), Values::event(str_repeat('e', Values::MAX_EVENT_LENGTH)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notEvents(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['event 42'];
        yield 'a delete' => ["event\x7F"];
        yield 'too long' => [str_repeat('e', Values::MAX_EVENT_LENGTH + 1)];
    }

    #[DataProvider('notEvents')]
    public function testAnEventIsRefused(string $event): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An event is identified by 1 to 190 visible characters.');

        Values::event($event);
    }

    public function testATitleIsTrimmed(): void
    {
        self::assertSame('Summer camp', Values::title('  Summer camp '));
        self::assertSame(str_repeat('t', Values::MAX_TITLE_LENGTH), Values::title(str_repeat('t', Values::MAX_TITLE_LENGTH)));
    }

    public function testABlankTitleIsRefused(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An album title is not empty.');

        Values::title('  ');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notTitles(): iterable
    {
        yield 'too long' => [str_repeat('t', Values::MAX_TITLE_LENGTH + 1)];
        yield 'two lines' => ["Summer\ncamp"];
        yield 'not UTF-8' => ["Summer \xFF"];
    }

    #[DataProvider('notTitles')]
    public function testATitleIsRefused(string $title): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An album title is at most 150 characters of printable UTF-8 on one line.');

        Values::title($title);
    }

    public function testADescriptionKeepsItsLinesAndTabs(): void
    {
        self::assertSame("First day\n\tthe lake", Values::description(" First day\r\n\tthe lake \n"));
        self::assertNull(Values::description(null));
        self::assertNull(Values::description(" \n "));
        self::assertSame(str_repeat('d', Values::MAX_DESCRIPTION_LENGTH), Values::description(str_repeat('d', Values::MAX_DESCRIPTION_LENGTH)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDescriptions(): iterable
    {
        yield 'too long' => [str_repeat('d', Values::MAX_DESCRIPTION_LENGTH + 1)];
        yield 'a control character' => ["First\u{1B}day"];
        yield 'not UTF-8' => ["First \xFF"];
    }

    #[DataProvider('notDescriptions')]
    public function testADescriptionIsRefused(string $description): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An album description is at most 5000 characters of UTF-8');

        Values::description($description);
    }

    public function testAnAlternativeTextAndACaption(): void
    {
        self::assertSame('A canoe', Values::alt(' A canoe '));
        self::assertNull(Values::alt(null));
        self::assertNull(Values::alt(''));
        self::assertSame(str_repeat('a', Values::MAX_ALT_LENGTH), Values::alt(str_repeat('a', Values::MAX_ALT_LENGTH)));
        self::assertSame('Day one', Values::caption('Day one '));
        self::assertNull(Values::caption(null));
        self::assertSame(str_repeat('c', Values::MAX_CAPTION_LENGTH), Values::caption(str_repeat('c', Values::MAX_CAPTION_LENGTH)));
    }

    public function testAnAlternativeTextTooLongIsRefused(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('An alternative text is at most 500 characters');

        Values::alt(str_repeat('a', Values::MAX_ALT_LENGTH + 1));
    }

    public function testACaptionOnTwoLinesIsRefused(): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A caption is at most 500 characters');

        Values::caption("Day\none");
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function pages(): iterable
    {
        yield 'one row' => [1, 0];
        yield 'the most rows' => [Values::MAX_PAGE, 10];
    }

    #[DataProvider('pages')]
    public function testAPage(int $limit, int $offset): void
    {
        $this->expectNotToPerformAssertions();

        Values::page($limit, $offset);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function notPages(): iterable
    {
        yield 'no row' => [0, 0];
        yield 'too many rows' => [Values::MAX_PAGE + 1, 0];
        yield 'a negative offset' => [10, -1];
    }

    #[DataProvider('notPages')]
    public function testAPageIsRefused(int $limit, int $offset): void
    {
        $this->expectException(InvalidGallery::class);
        $this->expectExceptionMessageIsOrContains('A listing returns 1 to 200 rows from an offset of 0 or more.');

        Values::page($limit, $offset);
    }
}
