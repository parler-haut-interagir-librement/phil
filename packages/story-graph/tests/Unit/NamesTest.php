<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Tests\Unit;

use Phil\StoryGraph\Names;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Names::class)]
final class NamesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function nodes(): iterable
    {
        yield 'a word' => ['Intro', true];
        yield 'words with spaces' => ['The dark cave', true];
        yield 'accents' => ['Fin heureuse', true];
        yield 'a digit' => ['7', true];
        yield '200 bytes' => [str_repeat('a', 200), true];
        yield '201 bytes' => [str_repeat('a', 201), false];
        yield 'empty' => ['', false];
        yield 'leading space' => [' Intro', false];
        yield 'trailing space' => ['Intro ', false];
        yield 'trailing no-break space' => ["Intro\u{A0}", false];
        yield 'leading next line' => ["\u{85}Intro", false];
        yield 'a tab inside' => ["In\ttro", false];
        yield 'a newline' => ["In\ntro", false];
        yield 'a bracket' => ['In[tro', false];
        yield 'a closing bracket' => ['In]tro', false];
        yield 'a brace' => ['In{tro', false];
        yield 'a closing brace' => ['In}tro', false];
        yield 'a pipe' => ['In|tro', false];
        yield 'a backslash' => ['In\\tro', false];
        yield 'an arrow' => ['In->tro', false];
        yield 'a back arrow' => ['In<-tro', false];
        yield 'a dash and a sign apart' => ['In-tro > x < y', true];
        yield 'invalid UTF-8' => ["In\xFFtro", false];
    }

    #[DataProvider('nodes')]
    public function testNodeIdentifiers(string $name, bool $valid): void
    {
        self::assertSame($valid, Names::isNode($name));
    }

    public function testSymbols(): void
    {
        self::assertTrue(Names::isSymbol('a'));
        self::assertTrue(Names::isSymbol('readCase_2.b-c'));
        self::assertTrue(Names::isSymbol('a'.str_repeat('b', 63)));
        self::assertFalse(Names::isSymbol('a'.str_repeat('b', 64)));
        self::assertFalse(Names::isSymbol('2a'));
        self::assertFalse(Names::isSymbol('_a'));
        self::assertFalse(Names::isSymbol(''));
        self::assertFalse(Names::isSymbol("a\n"));
        self::assertFalse(Names::isSymbol('a b'));
    }

    public function testTags(): void
    {
        self::assertTrue(Names::isTag('start'));
        self::assertTrue(Names::isTag('niveau:1'));
        self::assertTrue(Names::isTag(str_repeat('t', 64)));
        self::assertFalse(Names::isTag(str_repeat('t', 65)));
        self::assertFalse(Names::isTag(''));
        self::assertFalse(Names::isTag('two words'));
        self::assertFalse(Names::isTag('a[b'));
        self::assertFalse(Names::isTag('a]b'));
        self::assertFalse(Names::isTag('a{b'));
        self::assertFalse(Names::isTag('a}b'));
        self::assertFalse(Names::isTag('a\\b'));
        self::assertFalse(Names::isTag("a\x01"));
    }

    public function testStoryIdentifiersAndRevisions(): void
    {
        self::assertTrue(Names::isStory('3F2504E0-4F89-11D3-9A0C-0305E82C3301'));
        self::assertTrue(Names::isStory('course:12.lesson_3'));
        self::assertTrue(Names::isStory('a'.str_repeat('b', 127)));
        self::assertFalse(Names::isStory('a'.str_repeat('b', 128)));
        self::assertFalse(Names::isStory('-a'));
        self::assertFalse(Names::isStory('a b'));
        self::assertFalse(Names::isStory("a\n"));

        self::assertTrue(Names::isRevision('1'));
        self::assertTrue(Names::isRevision(str_repeat('~', 64)));
        self::assertFalse(Names::isRevision(str_repeat('a', 65)));
        self::assertFalse(Names::isRevision(''));
        self::assertFalse(Names::isRevision('a b'));
        self::assertFalse(Names::isRevision("a\n"));
    }

    public function testLinesAndBodies(): void
    {
        self::assertTrue(Names::isLine('Take the quiz'));
        self::assertTrue(Names::isLine(str_repeat('a', 1_024)));
        self::assertFalse(Names::isLine(str_repeat('a', 1_025)));
        self::assertFalse(Names::isLine(''));
        self::assertFalse(Names::isLine("two\nlines"));
        self::assertFalse(Names::isLine("\xFF"));

        self::assertTrue(Names::isBody(''));
        self::assertTrue(Names::isBody("Lines\n\tand\r\ntabs"));
        self::assertFalse(Names::isBody("a\x00"));
        self::assertFalse(Names::isBody("a\x08"));
        self::assertFalse(Names::isBody("a\x0B"));
        self::assertFalse(Names::isBody("a\x0C"));
        self::assertFalse(Names::isBody("a\x0E"));
        self::assertFalse(Names::isBody("a\x1F"));
        self::assertFalse(Names::isBody("a\x7F"));
        self::assertFalse(Names::isBody("\xFF"));
    }

    public function testValues(): void
    {
        self::assertTrue(Names::isValue(true));
        self::assertTrue(Names::isValue(Names::INTEGER_BOUND));
        self::assertTrue(Names::isValue(-Names::INTEGER_BOUND));
        self::assertFalse(Names::isValue(Names::INTEGER_BOUND + 1));
        self::assertFalse(Names::isValue(-Names::INTEGER_BOUND - 1));
        self::assertTrue(Names::isValue(str_repeat('a', 1_024)));
        self::assertFalse(Names::isValue(str_repeat('a', 1_025)));
        self::assertFalse(Names::isValue("\xFF"));
        self::assertFalse(Names::isValue(1.5));
        self::assertFalse(Names::isValue(null));
        self::assertSame('int', Names::kindOf(1));
        self::assertSame('bool', Names::kindOf(false));
        self::assertSame('string', Names::kindOf(''));
    }
}
