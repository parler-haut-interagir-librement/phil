<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Text;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class WordsTest extends TestCase
{
    /**
     * @param list<string> $clauses
     */
    #[DataProvider('typedWords')]
    public function testWords(string $typed, array $clauses): void
    {
        $box = new SearchBox();

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame([], $box->problems($typed));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function typedWords(): iterable
    {
        yield 'nothing' => ['', []];
        yield 'spaces of every width' => ["\u{FEFF} dés\u{A0}solo\tjeu\u{200B}carte\n\u{3000}", ['dés', 'solo', 'jeu', 'carte']];
        yield 'punctuation after a word' => ['dés, où? non! oui; etc…', ['dés', 'où', 'non', 'oui', 'etc']];
        yield 'several marks after a word' => ['quoi?!…', ['quoi']];
        yield 'punctuation on its own' => ['- ? … . -- ; dés', ['dés']];
        yield 'punctuation within a name' => ['C++ .NET #dnd @phil 1.5', ['C++', '.NET', '#dnd', '@phil', '1.5']];
        yield 'an emoji' => ['🎲', ['"🎲"']];
        yield 'a hyphen inside a word' => ['porte-clés', ['porte-clés']];
        yield 'an excluded word' => ['-dés', ['-dés']];
        yield 'an excluded word, with a minus sign' => ["\u{2212}dés", ['-dés']];
        yield 'two hyphens' => ['--dés', ['-"-dés"']];
        yield 'a hyphen before a space' => ['- dés', ['dés']];
        yield 'a hyphen before a closing mark' => ['-» dés', ['dés']];
        yield 'an apostrophe' => ["l’arbre d'ici", ['l’arbre', "d'ici"]];
        yield 'names no field has' => ['Re: 12:30 https://example.org', ['"Re:"', '"12:30"', '"https://example.org"']];
        yield 'closing marks that close nothing' => ['dés” »solo', ['dés', 'solo']];
        yield 'brackets, without labels' => ['[draft] [', ['"[draft]"']];
    }

    public function testAWordIsKeptAsItWasTyped(): void
    {
        $text = new SearchBox()->read('-Dés')->clauses[0];

        self::assertInstanceOf(Text::class, $text);
        self::assertSame('Dés', $text->text);
        self::assertFalse($text->phrase);
        self::assertTrue($text->excluded);
    }

    public function testTheLongestWord(): void
    {
        $box = new SearchBox();
        $longest = str_repeat('é', 100);

        self::assertSame([$longest], $box->clauses($longest.'?'));
        self::assertSame([], $box->problems($longest));
        self::assertSame(['dés'], $box->clauses($longest.'é dés'));
        self::assertSame(['value-too-long('.$longest.'é)'], $box->problems($longest.'é dés'));
        self::assertSame('100', $box->read($longest.'é')->problems[0]->parameters['limit']);
    }

    public function testAsManyWordsAsTheLimit(): void
    {
        $box = new SearchBox(limits: new ParserLimits(clauses: 2));

        self::assertSame([], $box->problems('un deux  '));
        self::assertSame(['un', 'deux'], $box->clauses('un deux trois -quatre'));
        self::assertSame(['too-many-clauses(trois -quatre)'], $box->problems('un deux trois -quatre'));
        self::assertSame('2', $box->read('un deux trois')->problems[0]->parameters['limit']);
        self::assertSame(['too-many-clauses("deux trois")'], new SearchBox(limits: new ParserLimits(clauses: 1))->problems('-un"deux trois"'));
    }

    /** A known shortcoming: the mark asks nothing, and is reported all the same. */
    public function testPunctuationAlonePastTheLimitIsNotReported(): void
    {
        self::assertSame([], new SearchBox(limits: new ParserLimits(clauses: 1))->problems('un ? … !'));
        self::assertSame(['too-many-clauses(? deux)'], new SearchBox(limits: new ParserLimits(clauses: 1))->problems('un  ? deux'));
        self::assertSame(['too-many-clauses(C++)'], new SearchBox(limits: new ParserLimits(clauses: 1))->problems('un C++'));
    }

    public function testTwentyClausesByDefault(): void
    {
        $box = new SearchBox();

        self::assertSame([], $box->problems(implode(' ', range(1, 20))));
        self::assertCount(20, $box->clauses(implode(' ', range(1, 21))));
        self::assertSame(['too-many-clauses(21)'], $box->problems(implode(' ', range(1, 21))));
    }
}
