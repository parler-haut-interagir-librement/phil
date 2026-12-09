<?php

declare(strict_types=1);

namespace Phil\EasyRead\Tests\Unit;

use Phil\EasyRead\Document;
use Phil\EasyRead\Finding;
use Phil\EasyRead\Sentence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Document::class)]
#[CoversClass(Sentence::class)]
#[CoversClass(Finding::class)]
final class DocumentTest extends TestCase
{
    public function testParagraphsAreSeparatedByABlankLine(): void
    {
        $document = Document::parse("One. Two!\n  \t\n\n  Three?\r\n\r\nFour…");

        self::assertSame([['One.', 'Two!'], ['Three?'], ['Four…']], $this->texts($document));
        self::assertSame(4, $document->countSentences());
        self::assertSame(4, $document->countWords());
    }

    public function testEachLineOfAParagraphIsReadOnItsOwn(): void
    {
        self::assertSame([['Bring', 'your card', 'a pen']], $this->texts(Document::parse("Bring\nyour card\r\na pen")));
        self::assertSame([['One', 'Two']], $this->texts(Document::parse("One\rTwo")));
    }

    public function testASentenceEndsBeforeASpaceAfterItsMarkAndAClosingQuote(): void
    {
        self::assertSame(
            [['He said «yes.»', 'Then (later.)', 'And "so."', 'Done.']],
            $this->texts(Document::parse('He said «yes.» Then (later.) And "so." Done.')),
        );
        self::assertSame([['3.5 days', 'e.g.', 'here']], $this->texts(Document::parse("3.5 days\ne.g. here")));
    }

    public function testBlankLinesAndEmptyPiecesGiveNoSentence(): void
    {
        $document = Document::parse("\n\n   \n\nOne.   \n\n\n\n");

        self::assertSame([['One.']], $this->texts($document));
        self::assertSame(1, $document->countWords());
        self::assertSame([], Document::parse('')->paragraphs);
        self::assertSame(0, Document::parse(' ')->countSentences());
    }

    public function testALineThatIsNotUtf8GivesNoSentence(): void
    {
        self::assertSame([['One.']], $this->texts(Document::parse("One.\na\xff b.")));
    }

    public function testSentencesAreNumberedFromOne(): void
    {
        $places = [];

        foreach (Document::parse("A. B.\n\nC.")->sentences() as [$p, $s, $sentence]) {
            $places[] = [$p, $s, $sentence->text];
        }

        self::assertSame([[1, 1, 'A.'], [1, 2, 'B.'], [2, 1, 'C.']], $places);
    }

    public function testWordsKeepTheirApostrophesAndHyphens(): void
    {
        $sentence = new Sentence("L'école, c'est-à-dire l’atelier, ouvre en 2026 à 8 h -- vite ' fin-");

        self::assertSame(["L'école", "c'est-à-dire", 'l’atelier', 'ouvre', 'en', '2026', 'à', '8', 'h', 'vite', 'fin'], $sentence->words);
        self::assertSame([], new Sentence('... !')->words);
    }

    public function testAnExcerptIsCut(): void
    {
        $sentence = new Sentence(str_repeat('é', 81));

        self::assertSame(str_repeat('é', 79).'…', $sentence->excerpt());
        self::assertSame('éé…', $sentence->excerpt(3));
        self::assertSame('ééé', new Sentence('ééé')->excerpt(3));
        self::assertSame(str_repeat('é', 80), new Sentence(str_repeat('é', 80))->excerpt());
        self::assertSame('abcd…', Finding::cut('abcdefgh', 5));
    }

    public function testAFindingCutsItsExcerpt(): void
    {
        $finding = new Finding('long-words', 2, 3, str_repeat('a', 90), 90, 12);

        self::assertSame(str_repeat('a', 79).'…', $finding->excerpt);
        self::assertSame(['rule' => 'long-words', 'paragraph' => 2, 'sentence' => 3, 'excerpt' => str_repeat('a', 79).'…', 'measure' => 90, 'limit' => 12], $finding->toArray());
        self::assertSame(['rule' => 'capitals', 'paragraph' => 1, 'sentence' => 0, 'excerpt' => 'CRA', 'measure' => null, 'limit' => null], new Finding('capitals', 1, 0, 'CRA')->toArray());
    }

    /**
     * @return list<list<string>>
     */
    private function texts(Document $document): array
    {
        return array_map(static fn (array $sentences): array => array_map(static fn (Sentence $sentence): string => $sentence->text, $sentences), $document->paragraphs);
    }
}
