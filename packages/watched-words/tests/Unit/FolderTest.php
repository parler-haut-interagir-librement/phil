<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Internal\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Folder::class)]
#[UsesClass(Evasion::class)]
final class FolderTest extends TestCase
{
    public function testSplitsATextIntoWordsWithTheirOffsets(): void
    {
        self::assertSame(
            [['Héllo', 0], ['$hit', 8], ['sh!t', 13], ['@ss', 18], ['a1', 24]],
            Folder::words('Héllo, $hit sh!t @ss!? a1'),
        );
    }

    public function testKeepsMarksAndFormatCharactersInsideAWord(): void
    {
        self::assertSame([["f\u{200B}u\u{301}ck", 0]], Folder::words("f\u{200B}u\u{301}ck"));
        self::assertSame([['a', 3]], Folder::words("\u{200B}a"));
    }

    public function testSymbolsAloneAreNoWord(): void
    {
        self::assertSame([], Folder::words('$$ @ !! ** ...'));
        self::assertSame([['a', 1]], Folder::words('!a!'));
    }

    public function testPatternsTakeStarsAsLetters(): void
    {
        self::assertSame([['*ab*', 0], ['*', 5], ['c', 7]], Folder::words('*ab* * c', true));
        self::assertSame([['ab', 1], ['c', 5]], Folder::words('*ab* c'));
    }

    public function testRawFormIsComposedWithoutFormatCharacters(): void
    {
        self::assertSame('é', Folder::raw("e\u{301}"));
        self::assertSame('Ab', Folder::raw("A\u{200B}b"));
    }

    public function testRawFormOfInvalidUtf8IsEmpty(): void
    {
        self::assertSame('', Folder::raw("\xff"));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function foldedWords(): iterable
    {
        yield 'ascii case' => ['HeLLo', 'hello'];
        yield 'accents' => ['Éléphant', 'elephant'];
        yield 'case folding' => ['Straße', 'strasse'];
        yield 'dotted capital i' => ['İ', 'i'];
        yield 'fullwidth' => ['Ｆｕｃｋ', 'fuck'];
        yield 'mathematical letters' => ['𝐟𝐮𝐜𝐤', 'fuck'];
        yield 'ligature' => ['ﬁx', 'fix'];
        yield 'format character' => ["f\u{200B}u\u{AD}ck", 'fuck'];
        yield 'leetspeak' => ['$h!7 @55 0n3 4', 'shit ass one a'];
        yield 'cyrillic lookalikes' => ['ѕһіт аВМНКОРСТУХԛԝј', 'shit abmhkopctyxqwj'];
        yield 'greek lookalikes' => ['ΑΒΕΙΚΝΟΡΤΥΧ', 'abeikvoptux'];
        yield 'leetspeak after unicode folding' => ['Ä$$', 'ass'];
    }

    #[DataProvider('foldedWords')]
    public function testFoldsWords(string $word, string $folded): void
    {
        self::assertSame($folded, new Folder(Evasion::all())->fold($word));
    }

    public function testLeetspeakAndLookalikesAreSettings(): void
    {
        $none = new Folder(Evasion::none());

        self::assertSame('$h!7', $none->fold('$H!7'));
        self::assertSame('ѕhіt', $none->fold('ЅHІT'));
        self::assertSame('shit', new Folder(new Evasion(lookalikes: false))->fold('$h!7'));
        self::assertSame('shit', new Folder(new Evasion(leetspeak: false))->fold('ѕһіт'));
    }

    public function testRepeatsAreASetting(): void
    {
        self::assertTrue(new Folder(Evasion::all())->collapses());
        self::assertFalse(new Folder(new Evasion(repeats: false))->collapses());
    }

    public function testCountsRepeatedLettersWhenAsked(): void
    {
        self::assertSame([['c', 1], ['o', 3], ['l', 1]], Folder::elements('coool', true));
        self::assertSame([['c', 1], ['o', 1], ['o', 1], ['l', 1]], Folder::elements('cool', false));
        self::assertSame([['é', 2], ['a', 1], ['é', 1]], Folder::elements('ééaé', true));
        self::assertSame([], Folder::elements('', true));
    }

    public function testStarsAlwaysMerge(): void
    {
        self::assertSame([['*', 3], ['a', 1], ['*', 1]], Folder::elements('***a*', false));
    }
}
