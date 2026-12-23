<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes\Tests\Unit;

use Phil\ReleaseNotes\Audience;
use Phil\ReleaseNotes\Category;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Phil\ReleaseNotes\NoteLine;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NoteLine::class)]
#[CoversClass(InvalidReleaseNote::class)]
#[CoversClass(Audience::class)]
final class NoteLineTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, Category, Audience}>
     */
    public static function lines(): iterable
    {
        yield 'a plain item' => ['* A new calendar.', 'A new calendar.', Category::New, Audience::Members];
        yield 'a hyphen' => ['- A new calendar.', 'A new calendar.', Category::New, Audience::Members];
        yield 'several spaces' => ['*    A new calendar.  ', 'A new calendar.', Category::New, Audience::Members];
        yield 'a category' => ['* [fixed] Dates in the past are refused.', 'Dates in the past are refused.', Category::Fixed, Audience::Members];
        yield 'an audience' => ['* [admins] The export is faster.', 'The export is faster.', Category::New, Audience::Admins];
        yield 'both' => ['* [improved] [admins] The export is faster.', 'The export is faster.', Category::Improved, Audience::Admins];
        yield 'both the other way' => ['* [admins] [improved] The export is faster.', 'The export is faster.', Category::Improved, Audience::Admins];
        yield 'tags without spaces' => ['* [fixed][admins]Done.', 'Done.', Category::Fixed, Audience::Admins];
        yield 'members written' => ['* [members] [new] Hello.', 'Hello.', Category::New, Audience::Members];
        yield 'a second category begins the text' => ['* [fixed] [new] Hello.', '[new] Hello.', Category::Fixed, Audience::Members];
        yield 'a second audience begins the text' => ['* [admins] [members] Hello.', '[members] Hello.', Category::New, Audience::Admins];
        yield 'an unknown tag begins the text' => ['* [beta] [fixed] Hello.', '[beta] [fixed] Hello.', Category::New, Audience::Members];
        yield 'an uppercase tag begins the text' => ['* [Fixed] Hello.', '[Fixed] Hello.', Category::New, Audience::Members];
        yield 'a Markdown link' => ['* [See the guide](https://example.org/doc).', '[See the guide](https://example.org/doc).', Category::New, Audience::Members];
        yield 'a tag inside the text' => ['* See [fixed] here.', 'See [fixed] here.', Category::New, Audience::Members];
        yield 'an emoji of several, joined' => ["* Family profiles \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", "Family profiles \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", Category::New, Audience::Members];
        yield 'a soft hyphen' => ["* An inter\u{AD}national calendar.", "An inter\u{AD}national calendar.", Category::New, Audience::Members];
        yield 'a zero-width non-joiner' => ["* \u{645}\u{6CC}\u{200C}\u{62E}\u{648}\u{627}\u{647}\u{645}", "\u{645}\u{6CC}\u{200C}\u{62E}\u{648}\u{627}\u{647}\u{645}", Category::New, Audience::Members];
        yield 'an ellipsis' => ['* Soon…', 'Soon…', Category::New, Audience::Members];
        yield 'a carriage return at the end' => ["* Hello.\r", 'Hello.', Category::New, Audience::Members];
    }

    #[DataProvider('lines')]
    public function testAnItemOfAListIsANote(string $line, string $text, Category $category, Audience $audience): void
    {
        $note = NoteLine::parse($line);

        self::assertNotNull($note);
        self::assertSame($text, $note->text);
        self::assertSame($category, $note->category);
        self::assertSame($audience, $note->audience);
        self::assertEquals($note, NoteLine::parse($note->toLine()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notItems(): iterable
    {
        yield 'a title' => ['# A new release is online'];
        yield 'a blank line' => [''];
        yield 'a star without a space' => ['*bold* text'];
        yield 'an indented item' => [' * Nested.'];
        yield 'a number' => ['1. First.'];
    }

    #[DataProvider('notItems')]
    public function testALineThatIsNotAnItemIsNoNote(string $line): void
    {
        self::assertNull(NoteLine::parse($line));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedItems(): iterable
    {
        yield 'an empty item' => ['* ', ''];
        yield 'tags alone' => ['* [fixed] [admins] ', ''];
        yield 'a tab inside' => ["* One\tTwo", "One\tTwo"];
        yield 'a line break inside' => ["* One\nTwo", "One\nTwo"];
        yield 'a line break after a tag' => ["* [fixed] One\nTwo", "One\nTwo"];
        yield 'an override of the direction' => ["* One \u{202E}owt", "One \u{202E}owt"];
        yield 'an isolate of the direction' => ["* One \u{2066}two", "One \u{2066}two"];
        yield 'nothing to see' => ["* \u{200D}\u{AD}", "\u{200D}\u{AD}"];
        yield 'an invisible space' => ["* \u{A0}\u{2003}", "\u{A0}\u{2003}"];
        yield 'invalid UTF-8' => ["* \xC3(", "\xC3("];
    }

    #[DataProvider('refusedItems')]
    public function testAnItemWhoseTextIsNoNoteIsRefused(string $line, string $text): void
    {
        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIs('A release note is one line of 1 to 1000 visible characters, without a control character nor one that turns the direction of the text; "'.mb_substr($text, 0, 40).'" is not.');

        NoteLine::parse($line);
    }

    public function testATextOfAThousandCharactersIsTakenAndOneMoreIsRefused(): void
    {
        self::assertSame(1_000, mb_strlen(new NoteLine(str_repeat('é', 1_000))->text));

        $this->expectException(InvalidReleaseNote::class);
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('é', 40).'" is not.');

        new NoteLine(str_repeat('é', 1_001));
    }

    public function testANoteBuiltByHandIsNewAndForMembersByDefault(): void
    {
        $note = new NoteLine('  Hello.  ');

        self::assertSame('Hello.', $note->text);
        self::assertSame(Category::New, $note->category);
        self::assertSame(Audience::Members, $note->audience);
        self::assertSame('* [new] [members] Hello.', $note->toLine());
        self::assertSame('* [fixed] [admins] Hello.', new NoteLine('Hello.', Category::Fixed, Audience::Admins)->toLine());
    }

    public function testAnAdministratorReadsBothAudiencesAndAMemberOnlyTheirs(): void
    {
        self::assertSame([Audience::Members, Audience::Admins], Audience::Admins->reads());
        self::assertSame([Audience::Members], Audience::Members->reads());
    }
}
