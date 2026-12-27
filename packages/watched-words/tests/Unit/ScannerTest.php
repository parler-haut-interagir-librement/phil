<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Hit;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\Internal\Matcher;
use Phil\WatchedWords\Internal\PatternWord;
use Phil\WatchedWords\Internal\Speller;
use Phil\WatchedWords\Internal\TextWord;
use Phil\WatchedWords\Outcome;
use Phil\WatchedWords\PatternKind;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\ScanResult;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Scanner::class)]
#[UsesClass(Action::class)]
#[UsesClass(Evasion::class)]
#[UsesClass(InvalidInput::class)]
#[UsesClass(Hit::class)]
#[UsesClass(Folder::class)]
#[UsesClass(Matcher::class)]
#[UsesClass(PatternWord::class)]
#[UsesClass(Speller::class)]
#[UsesClass(TextWord::class)]
#[UsesClass(ScanResult::class)]
#[UsesClass(WatchedWord::class)]
#[UsesClass(WatchList::class)]
#[UsesClass(Outcome::class)]
final class ScannerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function evasions(): iterable
    {
        yield 'plain' => ['fuck', 'what the fuck', ['fuck']];
        yield 'case' => ['fuck', 'FuCk you', ['FuCk']];
        yield 'repeats' => ['fuck', 'fuuuuck', ['fuuuuck']];
        yield 'leetspeak' => ['shit', 'oh $h!7', ['$h!7']];
        yield 'accents' => ['fuck', 'fück', ['fück']];
        yield 'fullwidth' => ['fuck', 'Ｆｕｃｋ', ['Ｆｕｃｋ']];
        yield 'zero-width space' => ['fuck', "f\u{200B}uck", ["f\u{200B}uck"]];
        yield 'lookalikes' => ['shit', 'ѕһіт', ['ѕһіт']];
        yield 'whole words only' => ['ass', 'a class, an assassin, ass.', ['ass']];
        yield 'twice' => ['bad', 'bad, BAD', ['bad', 'BAD']];
        yield 'leetspeak in the pattern' => ['h3ll', 'hell', ['hell']];
        yield 'repeats kept by the pattern' => ['cool', 'col cool cooool', ['cool', 'cooool']];
        yield 'phrase across punctuation' => ['go away', 'go -- away!', ['go -- away']];
        yield 'wildcard inside a word' => ['*cunt*', 'scunthorpe', ['scunthorpe']];
        yield 'lone star of a phrase' => ['kill * now', 'kill them now', ['kill them now']];
        yield 'phrase at the end' => ['bad day', 'a bad', []];
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('evasions')]
    public function testSeesThroughTheTricksOfEvasion(string $pattern, string $text, array $texts): void
    {
        $result = Scanner::test(new WatchedWord('e', $pattern, Action::Flag), $text);

        self::assertSame($texts, array_map(static fn (Hit $hit): string => $hit->text, $result->hits));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function spelledWords(): iterable
    {
        yield 'spaces' => ['fuck', 'oh f u c k that', ['f u c k']];
        yield 'dots' => ['fuck', 'oh f.u.c.k.', ['f.u.c.k']];
        yield 'dots and spaces' => ['fuck', 'f. u. c. k', ['f. u. c. k']];
        yield 'separators mixed' => ['fuck', 'f.u c . k', ['f.u c . k']];
        yield 'no-break space and tab' => ['fuck', "f\u{A0}u\tc k", ["f\u{A0}u\tc k"]];
        yield 'leetspeak' => ['shit', '$ h ! 7', ['$ h ! 7']];
        yield 'case and accents' => ['fuck', 'F Ü C K', ['F Ü C K']];
        yield 'repeats' => ['fuck', 'f f u u c k', ['f f u u c k']];
        yield 'wildcard' => ['fuck*', 'f u c k e d', ['f u c k e d']];
        yield 'after a one-letter word' => ['fuck', 'a f u c k', ['f u c k']];
        yield 'before a one-letter word' => ['fuck', 'f u c k !', ['f u c k']];
        yield 'after another separator' => ['fuck', 'x f.u.c.k', ['f.u.c.k']];
        yield 'before another separator' => ['you', 'y o u f.u.c.k', ['y o u']];
        yield 'after a word spelled another way' => ['you', 'f.u.c.k y o u', ['y o u']];
        yield 'one place for a wildcard' => ['*fuck*', 'a f u c k !', ['a f u c k !']];
        yield 'two words spelled out' => ['fuck', 'f u c k  y o u', ['f u c k']];
        yield 'twice' => ['bad', 'b a d, b.a.d', ['b a d', 'b.a.d']];
        yield 'spelled out and plain' => ['bad', 'b a d bad', ['b a d', 'bad']];
        yield 'inside a spelled word' => ['ass', 'c l a s s', []];
        yield 'letters of whole words' => ['bad', 'b ad, ba d, xb a d, b a dx', []];
        yield 'another line' => ['bad', "b\na\nd", []];
        yield 'other marks between' => ['bad', 'b, a, d', []];
        yield 'two letters' => ['as', 'a s', []];
        yield 'numbers alone' => ['ass', '4 5 5', []];
        yield 'not read across a phrase' => ['bad dog', 'b a d  d o g', []];
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('spelledWords')]
    public function testReadsSpelledWordsWhenAsked(string $pattern, string $text, array $texts): void
    {
        $entry = new WatchedWord('entry', $pattern, Action::Block);

        self::assertSame($texts, array_map(static fn (Hit $hit): string => $hit->text, Scanner::test($entry, $text, new Evasion(spacedLetters: true))->hits));
    }

    public function testDoesNotReadSpelledWordsByDefault(): void
    {
        $entry = new WatchedWord('entry', 'fuck', Action::Block);

        foreach ([new Evasion(), Evasion::all(), Evasion::none()] as $evasion) {
            self::assertSame([], Scanner::test($entry, 'f u c k and f.u.c.k', $evasion)->hits);
        }
    }

    public function testACaseSensitiveEntryReadsSpelledWordsAsTyped(): void
    {
        $entry = new WatchedWord('entry', 'NASA', Action::Block, caseSensitive: true);

        self::assertCount(1, Scanner::test($entry, 'N.A.S.A', new Evasion(spacedLetters: true))->hits);
        self::assertCount(0, Scanner::test($entry, 'n.a.s.a', new Evasion(spacedLetters: true))->hits);
    }

    public function testAnAllowedWordIsAllowedWhenSpelledOut(): void
    {
        $scanner = new Scanner(new WatchList([new WatchedWord('entry', '*cunt*', Action::Censor)], ['scunthorpe'], new Evasion(spacedLetters: true)));

        self::assertSame([], $scanner->scan('S c u n t h o r p e')->hits);
        self::assertSame('oh *******', $scanner->scan('oh c u n t')->rewritten('*'));
    }

    public function testEachEntryReadsASpelledWord(): void
    {
        $scanner = new Scanner(new WatchList([new WatchedWord('wide', '*bad*', Action::Flag), new WatchedWord('exact', 'bad', Action::Flag)], [], new Evasion(spacedLetters: true)));

        self::assertSame(['wide' => 'a b a d', 'exact' => 'b a d'], array_column($scanner->scan('a b a d')->hits, 'text', 'entry'));
    }

    public function testATextTheExpressionEngineGivesUpOnIsIncomplete(): void
    {
        $entry = new WatchedWord('entry', 'bad', Action::Flag);
        // Built before the limits: an entry is read by an expression too, which would give up as well.
        $scanners = [new Scanner(new WatchList([$entry])), new Scanner(new WatchList([$entry], [], new Evasion(spacedLetters: true)))];
        $limits = [(string) \ini_get('pcre.jit'), (string) \ini_get('pcre.backtrack_limit')];
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $results = array_map(static fn (Scanner $scanner): ScanResult => $scanner->scan('b a d'), $scanners);
        } finally {
            ini_set('pcre.jit', $limits[0]);
            ini_set('pcre.backtrack_limit', $limits[1]);
        }

        self::assertSame([true, true], array_column($results, 'truncated'));
        self::assertSame([[], []], array_column($results, 'hits'));
    }

    public function testReadsALongRunOfLettersOnce(): void
    {
        $scanner = new Scanner(new WatchList([new WatchedWord('entry', '*bad*', Action::Flag)], [], new Evasion(spacedLetters: true)));
        $text = str_repeat('x.y ', 20_000).'b a d';
        $hits = $scanner->scan($text)->hits;

        self::assertCount(1, $hits);
        self::assertSame(\strlen($text), $hits[0]->length);
    }

    public function testWithoutEvasionComparesFoldedLettersOnly(): void
    {
        $entry = new WatchedWord('e', 'shit', Action::Flag);

        foreach (['$h!7', 'shiiit', 'ѕһіт'] as $text) {
            self::assertSame([], Scanner::test($entry, $text, Evasion::none())->hits, $text);
        }

        self::assertCount(1, Scanner::test($entry, 'SHÏT', Evasion::none())->hits);
    }

    public function testAHitCarriesItsEntryAndBytes(): void
    {
        $result = new Scanner(new WatchList([new WatchedWord('r', 'darn  it', Action::Replace, 'oh well')]))->scan('Hé, darn it!');

        self::assertEquals([new Hit('r', Action::Replace, 'oh well', 5, 7, 'darn it')], $result->hits);
        self::assertSame('Hé, darn it!', $result->text);
        self::assertSame([], $result->failed);
        self::assertFalse($result->truncated);
    }

    public function testACaseSensitiveEntryComparesTheWordAsTyped(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('cs', 'NASA', Action::Flag, null, PatternKind::Words, true),
            new WatchedWord('ci', 'nasa', Action::Tag, 'space'),
        ]));

        self::assertSame(
            [['ci', 'nasa'], ['cs', 'NASA'], ['ci', 'NASA'], ['ci', 'N4SA']],
            array_map(static fn (Hit $hit): array => [$hit->entry, $hit->text], $scanner->scan('nasa NASA N4SA')->hits),
        );
        self::assertSame(['ci'], array_map(static fn (Hit $hit): string => $hit->entry, $scanner->scan('N4SA')->hits));
    }

    public function testACaseSensitiveEntryComparesRepeatedLettersOneByOne(): void
    {
        foreach ([new Evasion(), Evasion::none()] as $evasion) {
            $entry = new WatchedWord('cs', 'Cool', Action::Flag, null, PatternKind::Words, true);

            self::assertCount(1, Scanner::test($entry, 'Cool', $evasion)->hits);
            self::assertCount(0, Scanner::test($entry, 'Coool', $evasion)->hits);
            self::assertCount(0, Scanner::test($entry, 'Col', $evasion)->hits);
        }
    }

    public function testACaseSensitiveEntryIgnoresFormatCharactersAndComposition(): void
    {
        $entry = new WatchedWord('cs', 'Café', Action::Flag, null, PatternKind::Words, true);

        self::assertCount(1, Scanner::test($entry, "Cafe\u{301}")->hits);
        self::assertCount(1, Scanner::test($entry, "Ca\u{200B}fé")->hits);
        self::assertCount(0, Scanner::test($entry, 'café')->hits);
    }

    public function testARegexEntryMatchesTheTextAsTyped(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('phone', '\d{3}-\d{4}', Action::Hold, null, PatternKind::Regex),
            new WatchedWord('shout', '[A-Z]{5,}', Action::Flag, null, PatternKind::Regex, true),
            new WatchedWord('ci', 'buy now', Action::Flag, null, PatternKind::Regex),
        ]));
        $result = $scanner->scan('BUY NOW: 555-1234 or 555-9876, HURRY');

        self::assertSame(
            [['ci', 0, 'BUY NOW'], ['phone', 9, '555-1234'], ['phone', 21, '555-9876'], ['shout', 31, 'HURRY']],
            array_map(static fn (Hit $hit): array => [$hit->entry, $hit->offset, $hit->text], $result->hits),
        );
    }

    public function testARegexEntrySkipsEmptyMatches(): void
    {
        $result = Scanner::test(new WatchedWord('e', '\bx|(?=y)', Action::Flag, null, PatternKind::Regex), 'y x y');

        self::assertSame(['x'], array_map(static fn (Hit $hit): string => $hit->text, $result->hits));
    }

    public function testARegexThatGivesUpHoldsTheText(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('slow', '(a+)+$', Action::Flag, null, PatternKind::Regex),
            new WatchedWord('word', 'hello', Action::Tag, 'greeting'),
        ]), 20_000);
        $result = $scanner->scan('hello '.str_repeat('a', 5000).'!');

        self::assertSame(['slow'], $result->failed);
        self::assertSame(['greeting'], $result->tags());
        self::assertSame(Outcome::Hold, $result->outcome());
    }

    public function testARegexThatGivesUpLeavesTheOthersRunning(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('slow', '(a+)+$', Action::Flag, null, PatternKind::Regex),
            new WatchedWord('fast', 'hello', Action::Tag, 'greeting', PatternKind::Regex),
        ]), 20_000);
        $result = $scanner->scan('hello '.str_repeat('a', 5000).'!');

        self::assertSame(['slow'], $result->failed);
        self::assertSame(['greeting'], $result->tags());
    }

    public function testAllowedWordsDropTheHitsInsideThem(): void
    {
        $list = new WatchList([
            new WatchedWord('c', '*cunt*', Action::Censor),
            new WatchedWord('r', 'horp', Action::Flag, null, PatternKind::Regex),
            new WatchedWord('ass', '*ass*', Action::Flag),
        ], ['Scunthorpe united', 'classic']);
        $result = new Scanner($list)->scan('scunthorpe united, scunthorpe, classic class');

        self::assertSame(
            [['c', 'scunthorpe'], ['r', 'horp'], ['ass', 'class']],
            array_map(static fn (Hit $hit): array => [$hit->entry, $hit->text], $result->hits),
        );
        self::assertSame(19, $result->hits[0]->offset);
    }

    public function testAHitAcrossTheEdgeOfAnAllowedWordStays(): void
    {
        $list = new WatchList([new WatchedWord('p', 'bad day', Action::Flag)], ['bad']);

        self::assertCount(1, new Scanner($list)->scan('bad day')->hits);
    }

    public function testHitsFollowTheTextThenTheLongestThenTheList(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('z', 'day', Action::Flag),
            new WatchedWord('y', 'bad', Action::Flag),
            new WatchedWord('x', 'bad day', Action::Flag),
            new WatchedWord('w', 'BAD', Action::Flag, null, PatternKind::Words, true),
            new WatchedWord('v', 'bad', Action::Tag, 'b', PatternKind::Regex),
        ]));

        self::assertSame(
            ['x', 'y', 'w', 'v', 'z'],
            array_map(static fn (Hit $hit): string => $hit->entry, $scanner->scan('BAD day')->hits),
        );
    }

    public function testKeepsAtMostItsHits(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('w', 'spam', Action::Flag),
            new WatchedWord('r', 'eggs', Action::Flag, null, PatternKind::Regex),
        ]), maxHits: 3);

        $exact = $scanner->scan('spam spam eggs');
        self::assertCount(3, $exact->hits);
        self::assertFalse($exact->truncated);

        $words = $scanner->scan('spam spam spam spam');
        self::assertCount(3, $words->hits);
        self::assertTrue($words->truncated);
        self::assertSame(Outcome::Hold, $words->outcome());

        $regex = $scanner->scan('spam spam eggs eggs');
        self::assertCount(3, $regex->hits);
        self::assertTrue($regex->truncated);
    }

    public function testCaseSensitiveHitsCountTowardsTheLimit(): void
    {
        $scanner = new Scanner(new WatchList([
            new WatchedWord('a', 'spam', Action::Flag),
            new WatchedWord('b', 'SPAM', Action::Flag, null, PatternKind::Words, true),
        ]), maxHits: 1);

        self::assertTrue($scanner->scan('SPAM')->truncated);
    }

    public function testReadsUpToItsLimit(): void
    {
        $scanner = new Scanner(new WatchList([new WatchedWord('a', 'word', Action::Flag)]), 10);

        self::assertCount(2, $scanner->scan('word word.')->hits);

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('The scanner reads at most 10 bytes.');
        $scanner->scan('word word..');
    }

    public function testReadsUtf8Only(): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A scanned text is UTF-8.');
        new Scanner(new WatchList())->scan("bad\xff");
    }

    public function testAnEmptyTextIsClean(): void
    {
        self::assertTrue(new Scanner(new WatchList([new WatchedWord('a', 'word', Action::Flag)]))->scan('')->isClean());
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'no bytes' => [0, 1, 'A scanner reads from 1 byte to 10,000,000 bytes.'];
        yield 'too many bytes' => [10_000_001, 1, 'A scanner reads from 1 byte to 10,000,000 bytes.'];
        yield 'no hits' => [1, 0, 'A scanner keeps from 1 to 100,000 hits.'];
        yield 'too many hits' => [1, 100_001, 'A scanner keeps from 1 to 100,000 hits.'];
    }

    #[DataProvider('invalidLimits')]
    public function testRefusesLimitsOutOfBounds(int $bytes, int $hits, string $message): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains($message);
        new Scanner(new WatchList(), $bytes, $hits);
    }

    public function testAcceptsTheWidestLimits(): void
    {
        $scanner = new Scanner(new WatchList(), 10_000_000, 100_000);

        self::assertTrue($scanner->scan(str_repeat('a ', 100_000))->isClean());
        self::assertSame(Scanner::DEFAULT_MAX_BYTES, 100_000);
        self::assertSame(Scanner::DEFAULT_MAX_HITS, 1_000);
    }

    public function testReadsTheDefaultNumberOfBytes(): void
    {
        $scanner = new Scanner(new WatchList());
        $scanner->scan(str_repeat('a', 100_000));

        $this->expectException(InvalidInput::class);
        $scanner->scan(str_repeat('a', 100_001));
    }

    public function testKeepsTheDefaultNumberOfHits(): void
    {
        $scanner = new Scanner(new WatchList([new WatchedWord('a', 'a', Action::Flag)]));

        self::assertFalse($scanner->scan(str_repeat('a ', 1_000))->truncated);
        self::assertTrue($scanner->scan(str_repeat('a ', 1_001))->truncated);
    }

    public function testTheListStaysReadable(): void
    {
        $list = new WatchList([new WatchedWord('a', 'a', Action::Flag)]);

        self::assertSame($list, new Scanner($list)->list);
    }
}
