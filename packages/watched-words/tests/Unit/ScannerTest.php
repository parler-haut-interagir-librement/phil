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
