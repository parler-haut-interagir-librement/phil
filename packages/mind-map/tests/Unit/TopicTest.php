<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Exception\InvalidMindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Topic::class)]
#[CoversClass(InvalidMindMap::class)]
final class TopicTest extends TestCase
{
    public function testATopicHoldsItsTextChildrenAndFold(): void
    {
        $child = new Topic('c', 'Child');
        $topic = new Topic('t_1-A', 'Idea', [$child], true);

        self::assertSame('t_1-A', $topic->id);
        self::assertSame('Idea', $topic->text);
        self::assertSame([$child], $topic->children);
        self::assertTrue($topic->folded);
        self::assertFalse($topic->isLeaf());
        self::assertTrue($child->isLeaf());
        self::assertFalse($child->folded);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['a b'];
        yield 'a dot' => ['a.b'];
        yield 'a line break after' => ["a\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    #[DataProvider('invalidIds')]
    public function testAnIdIsOneToSixtyFourLettersDigitsUnderscoresOrHyphens(string $id): void
    {
        self::assertFalse(Topic::isValidId($id));

        try {
            new Topic($id, 'Idea');
            self::fail('The id was accepted.');
        } catch (InvalidMindMap $invalidMindMap) {
            self::assertSame('id', $invalidMindMap->path);
            self::assertSame('The mind map is invalid at id: an id is 1 to 64 letters, digits, "_" or "-".', $invalidMindMap->getMessage());
        }
    }

    public function testTheLongestIdIsAccepted(): void
    {
        self::assertTrue(Topic::isValidId(str_repeat('a', 64)));
        self::assertSame(str_repeat('Z', 64), new Topic(str_repeat('Z', 64), 'Idea')->id);
    }

    public function testATopicHasAText(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('text', 'a topic has a text'));

        new Topic('t', '');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unnormalizedTexts(): iterable
    {
        yield 'a space before' => [' Idea'];
        yield 'a space after' => ['Idea '];
        yield 'two spaces' => ['An  idea'];
        yield 'a line break' => ["An\nidea"];
        yield 'a tab' => ["An\tidea"];
        yield 'a no-break space' => ["An\u{A0}idea"];
    }

    #[DataProvider('unnormalizedTexts')]
    public function testATextIsOneLineWithSingleSpaces(string $text): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('text', 'a text is one line, its spaces single, none at either end'));

        new Topic('t', $text);
    }

    public function testATextHoldsAtMostAThousandCharacters(): void
    {
        self::assertSame(1000, mb_strlen(new Topic('t', str_repeat('é', 1000))->text));

        $this->expectExceptionObject(InvalidMindMap::at('text', 'a text holds at most 1000 characters'));

        new Topic('t', str_repeat('é', 1001));
    }

    public function testNormalizingMakesOneLineWithSingleSpaces(): void
    {
        self::assertSame('An idea for the plot', Topic::normalizeText("  An\u{A0}idea\r\n\tfor \x00the\u{2028}plot\u{FFFE}\u{FFFF} "));
        self::assertSame('', Topic::normalizeText(" \n "));
        self::assertSame('Élan', Topic::normalizeText('Élan'));
    }

    public function testNormalizingRefusesWhatIsNotUtf8(): void
    {
        $this->expectExceptionObject(InvalidMindMap::at('text', 'a text is UTF-8'));

        Topic::normalizeText("\xC3\x28");
    }

    public function testTheWithMethodsReturnChangedCopies(): void
    {
        $topic = new Topic('t', 'Idea');
        $child = new Topic('c', 'Child');

        $renamed = $topic->withText('Better idea');
        self::assertSame('Better idea', $renamed->text);
        self::assertSame('t', $renamed->id);
        self::assertSame('Idea', $topic->text);

        $parent = $topic->withFolded(true)->withChildren([$child]);
        self::assertSame([$child], $parent->children);
        self::assertTrue($parent->folded);
        self::assertSame([$child], $parent->withText('Renamed')->children);
        self::assertTrue($parent->withText('Renamed')->folded);
        self::assertSame('Idea', $parent->withFolded(false)->text);
        self::assertSame([$child], $parent->withFolded(false)->children);
        self::assertSame('t', $parent->withFolded(false)->id);
        self::assertSame('t', $parent->withChildren([])->id);
        self::assertTrue($parent->withChildren([])->folded);
    }

    public function testRenamingChecksTheText(): void
    {
        $this->expectException(InvalidMindMap::class);

        new Topic('t', 'Idea')->withText('');
    }

    public function testAnExceptionWithoutPathSaysSo(): void
    {
        $exception = InvalidMindMap::because('it is empty');

        self::assertSame('', $exception->path);
        self::assertSame('it is empty', $exception->reason);
        self::assertSame('The mind map is invalid: it is empty.', $exception->getMessage());
    }
}
