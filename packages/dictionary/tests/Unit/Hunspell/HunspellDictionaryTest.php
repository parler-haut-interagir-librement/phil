<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit\Hunspell;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Hunspell\AffixRule;
use Phil\Dictionary\Hunspell\HunspellDictionary;
use Phil\Dictionary\Hunspell\WordBreaks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HunspellDictionary::class)]
#[CoversClass(AffixRule::class)]
#[CoversClass(WordBreaks::class)]
final class HunspellDictionaryTest extends TestCase
{
    public function testADictionaryInLatin1IsReadInUtf8(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SET ISO8859-1\nTRY \xE9a\nSFX S Y 1\nSFX S 0 s .\n", "1\n\xE9t\xE9/S\n");

        self::assertTrue($dictionary->isKnown('été'));
        self::assertTrue($dictionary->isKnown('étés'));
        self::assertSame(['é', 'a'], $dictionary->tryCharacters);
    }

    public function testAMarkOfEncodingOpeningTheAffixFileIsSkipped(): void
    {
        $dictionary = HunspellDictionary::fromStrings("\u{FEFF}SFX S Y 1\nSFX S 0 s .\n", 'chat/S');

        self::assertTrue($dictionary->isKnown('chats'));
    }

    public function testAnEncodingMbstringDoesNotKnowIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('The Hunspell encoding "KLINGON-1" is not one mbstring converts.');

        HunspellDictionary::fromStrings("SET KLINGON-1\n", '');
    }

    public function testAnAffixFileThatIsNotInItsEncodingIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('The Hunspell files are written in the encoding their SET names, UTF-8.');

        HunspellDictionary::fromStrings("SFX S Y 1\nSFX S 0 s \xC9.\n", 'chat/S');
    }

    public function testAWordFileThatIsNotInItsEncodingIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);

        HunspellDictionary::fromStrings("SET UTF-8\n", "\xC9t\xC9");
    }

    public function testMicrosoftCodePagesAreNamedAsMbstringNamesThem(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SET microsoft-cp1251\n", "\xE4\xEE\xEC");

        self::assertTrue($dictionary->isKnown('дом'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function flagSyntaxes(): iterable
    {
        yield 'long flags' => ["FLAG long\nSFX Aa Y 1\nSFX Aa 0 s .\nSFX Bb Y 1\nSFX Bb 0 x .\n", "chat/AaBb\nchien/Bb", 'chats'];
        yield 'numbered flags' => ["FLAG num\nSFX 101 Y 1\nSFX 101 0 s .\nSFX 7 Y 1\nSFX 7 0 x .\n", "chat/101,7\nchien/7", 'chats'];
        yield 'UTF-8 flags' => ["FLAG UTF-8\nSFX é Y 1\nSFX é 0 s .\nSFX ç Y 1\nSFX ç 0 x .\n", "chat/éç\nchien/ç", 'chats'];
        yield 'aliases' => ["AF 2\nAF Sx\nAF x\nSFX S Y 1\nSFX S 0 s .\nSFX x Y 1\nSFX x 0 x .\n", "chat/1\nchien/2", 'chats'];
    }

    #[DataProvider('flagSyntaxes')]
    public function testTheFlagsAreReadInTheSyntaxTheAffixFileDeclares(string $affixes, string $words, string $known): void
    {
        $dictionary = HunspellDictionary::fromStrings($affixes, $words);

        self::assertTrue($dictionary->isKnown($known));
        self::assertTrue($dictionary->isKnown('chatx'));
        self::assertTrue($dictionary->isKnown('chienx'));
        self::assertFalse($dictionary->isKnown('chiens'));
    }

    public function testAnUnknownAliasGivesNoFlag(): void
    {
        $dictionary = HunspellDictionary::fromStrings("AF 1\nAF S\nSFX S Y 1\nSFX S 0 s .\n", "chat/9\nchien/0");

        self::assertTrue($dictionary->isKnown('chat'));
        self::assertFalse($dictionary->isKnown('chats'));
        self::assertFalse($dictionary->isKnown('chiens'));
    }

    public function testAPrefixAndASuffixCombineOnlyWhenBothAllowIt(): void
    {
        $affixes = "PFX R Y 1\nPFX R 0 re .\nPFX U N 1\nPFX U 0 un .\nSFX S Y 1\nSFX S 0 s .\nSFX D N 1\nSFX D 0 ed .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, 'do/RUSD');

        foreach (['redo', 'undo', 'dos', 'doed', 'redos'] as $word) {
            self::assertTrue($dictionary->isKnown($word), $word);
        }
        foreach (['undos', 'redoed', 'unredo'] as $word) {
            self::assertFalse($dictionary->isKnown($word), $word);
        }
    }

    public function testAStemWithBothFlagsIsNeededForBothAffixes(): void
    {
        $affixes = "PFX R Y 1\nPFX R 0 re .\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "do/R\ndo/S");

        self::assertTrue($dictionary->isKnown('redo'));
        self::assertTrue($dictionary->isKnown('dos'));
        self::assertFalse($dictionary->isKnown('redos'));
    }

    public function testAConditionIsCheckedAtTheEdgeOfTheStemWhereTheAffixGoes(): void
    {
        $affixes = "PFX U Y 1\nPFX U 0 un [^u]a.\nSFX S Y 2\nSFX S y ies [^aeiou]y\nSFX S 0 x a.c\nSFX T Y 1\nSFX T é ées é\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "abc/S\nhappy/SU\nbatty/U\nuat/U\nsalé/T");

        foreach (['happies', 'abcx', 'unhappy', 'unbatty', 'salées'] as $word) {
            self::assertTrue($dictionary->isKnown($word), $word);
        }
        foreach (['unuat', 'batties', 'abx', 'saléées'] as $word) {
            self::assertFalse($dictionary->isKnown($word), $word);
        }
    }

    public function testAStemNeedingAnAffixIsNotAWordAlone(): void
    {
        $affixes = "NEEDAFFIX *\nPFX R Y 1\nPFX R 0 re .\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "spond/*R\nfoo/*S");

        self::assertFalse($dictionary->isKnown('spond'));
        self::assertTrue($dictionary->isKnown('respond'));
        self::assertTrue($dictionary->isKnown('foos'));
    }

    public function testAForbiddenFormIsUnknownThoughItsAffixesWouldGiveIt(): void
    {
        $affixes = "FORBIDDENWORD !\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "fish/S\nfishs/!\nkrak/!S");

        self::assertTrue($dictionary->isKnown('fish'));
        self::assertFalse($dictionary->isKnown('fishs'));
        self::assertFalse($dictionary->isKnown('krak'));
        self::assertFalse($dictionary->isKnown('kraks'));
    }

    public function testAWordMarkedNoSuggestIsKnownButNotSuggestible(): void
    {
        $affixes = "NOSUGGEST %\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "damn/%S\nbank/S\nbank/%");

        self::assertTrue($dictionary->isKnown('damns'));
        self::assertFalse($dictionary->isSuggestible('damns'));
        self::assertTrue($dictionary->isSuggestible('bank'));
        self::assertFalse($dictionary->isSuggestible('unknown'));
    }

    public function testTheReplacementTableReadsUnderscoresAsSpaces(): void
    {
        $dictionary = HunspellDictionary::fromStrings("REP 2\nREP alot a_lot\nREP lonely\n", '');

        self::assertSame([['alot', 'a lot']], $dictionary->replacements);
    }

    public function testTheWordCountOpensOnlyTheFirstLine(): void
    {
        $dictionary = HunspellDictionary::fromStrings('', " 3 \n42\n\nnine");

        self::assertFalse($dictionary->isKnown('3'));
        self::assertTrue($dictionary->isKnown('42'));
        self::assertTrue($dictionary->isKnown('nine'));
    }

    public function testMorphologicalFieldsAreSetAside(): void
    {
        $dictionary = HunspellDictionary::fromStrings('', "dragon po:noun\ncity\tst:city\nice cream\nand\\/or/X\nnine  ");

        self::assertTrue($dictionary->isKnown('dragon'));
        self::assertTrue($dictionary->isKnown('city'));
        self::assertTrue($dictionary->isKnown('ice cream'));
        self::assertTrue($dictionary->isKnown('and/or'));
        self::assertTrue($dictionary->isKnown('nine'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadableAffixes(): iterable
    {
        yield 'a kind alone' => ["PFX\n", 'The affix line "PFX" reads "PFX flag Y|N count", then "PFX flag strip add condition".'];
        yield 'a class without its count' => ["SFX S Y\n", 'The affix line "SFX S Y" reads "SFX flag Y|N count", then "SFX flag strip add condition".'];
        yield 'a class neither Y nor N' => ["PFX S X 1\n", 'The affix class line "PFX S X 1" reads "PFX flag Y|N count".'];
        yield 'a class of a count that is not a number' => ["SFX S Y one\n", 'The affix class line "SFX S Y one" reads "SFX flag Y|N count".'];
        yield 'a class of a count followed by letters' => ["SFX S Y 1x\n", 'The affix class line "SFX S Y 1x" reads "SFX flag Y|N count".'];
        yield 'a rule after its class is full' => ["SFX S Y 1\nSFX S 0 s .\nSFX S 0 x .\n", 'The affix class line "SFX S 0 x ." reads "SFX flag Y|N count".'];
        yield 'a rule without its addition' => ["SFX S Y 1\nSFX S 0\n", 'The affix line "SFX S 0" reads "SFX flag Y|N count", then "SFX flag strip add condition".'];
        yield 'an unclosed bracket' => ["SFX S Y 1\nSFX S 0 s [^s\n", 'The affix condition "[^s" closes its bracket.'];
        yield 'an empty bracket' => ["SFX S Y 1\nSFX S 0 s [^]\n", 'The affix condition "[^]" lists a character in each bracket.'];
    }

    #[DataProvider('unreadableAffixes')]
    public function testAnAffixLineThatCannotBeReadIsRefused(string $affixes, string $message): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs($message);

        HunspellDictionary::fromStrings($affixes, '');
    }

    public function testARuleWithoutConditionAddsToAnyStemAndItsContinuationFlagsAreNoPartOfTheAddition(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX S Y 1\nSFX S 0 s/X\n", 'chat/S');

        self::assertTrue($dictionary->isKnown('chats'));
        self::assertFalse($dictionary->isKnown('chats/X'));
    }

    public function testTheAdditionIsNeverTheWholeWord(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX S Y 1\nSFX S a b .\nPFX P Y 1\nPFX P a b .\n", "a/SP\nxa/S\nay/P");

        self::assertFalse($dictionary->isKnown('b'));
        self::assertFalse($dictionary->isKnown(''));
        self::assertTrue($dictionary->isKnown('xb'));
        self::assertTrue($dictionary->isKnown('by'));
    }

    /**
     * Lines of the French dictionary of LibreOffice: the elisions are allowed by the suffix, « vais » is the whole
     * addition.
     */
    public function testTheElisionsAndTheIrregularVerbsOfFrenchAreKnown(): void
    {
        $affixes = <<<'AFF_WRAP'
            FLAG long
            FULLSTRIP
            PFX n' Y 1
            PFX n' 0 n' [aeiou]
            PFX j' Y 1
            PFX j' 0 j' [aeiou]
            SFX a0 Y 2
            SFX a0 er e/j'n'q' [^y]er
            SFX a0 er ons/n'q' [^y]er
            SFX aA Y 1
            SFX aA aller vais/j'n'q' aller
            SFX N0 N 1
            SFX N0 er ez/n' er
            AFF_WRAP;
        $dictionary = HunspellDictionary::fromStrings($affixes, "2\naimer/a0p+N0\naller/aA\n");

        foreach (['vais', 'aime', "j'aime", 'aimons', "n'aimons", 'aimez'] as $known) {
            self::assertTrue($dictionary->isKnown($known), $known);
        }

        foreach (["j'aimons", "j'aimer", "n'aimez", "n'", ''] as $unknown) {
            self::assertFalse($dictionary->isKnown($unknown), $unknown);
        }
    }

    public function testTheContinuationFlagsAreReadThroughTheAliases(): void
    {
        $dictionary = HunspellDictionary::fromStrings("AF 2\nAF S\nAF PQ\nPFX P Y 1\nPFX P 0 re .\nSFX S Y 1\nSFX S 0 s/2 .\n", 'chat/1');

        self::assertTrue($dictionary->isKnown('rechats'));
        self::assertFalse($dictionary->isKnown('rechat'));
    }

    public function testAnEmptyWordIsUnknownThoughAStemMayBeStrippedWhole(): void
    {
        $dictionary = HunspellDictionary::fromStrings("FULLSTRIP\nSFX S Y 1\nSFX S a 0 .\n", 'a/S');

        self::assertFalse($dictionary->isKnown(''));
    }

    public function testAWordIsGivenAsTheDictionaryWritesIt(): void
    {
        $dictionary = HunspellDictionary::fromStrings("ICONV 3\nICONV ’ '\nICONV ﬁ fi\nICONV ﬁ’ F\nICONV x\n", "don't");

        self::assertSame("don't", $dictionary->asWritten('don’t'));
        self::assertSame('fin F', $dictionary->asWritten('ﬁn ﬁ’'), 'The longest match goes first.');
        self::assertSame("caf\u{E9}", $dictionary->asWritten("cafe\u{301}"));
        self::assertSame('x3', $dictionary->asWritten('x3'));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function breaks(): iterable
    {
        yield 'the default' => ['', '-dit-il-', ['', '-', 'dit', '-', 'il', '-', '']];
        yield 'a hyphen inside only' => ["BREAK 1\nBREAK -\n", '-dit-il-', ['-dit', '-', 'il-']];
        yield 'none' => ["BREAK 0\n", 'dit-il', ['dit-il']];
        yield 'several, quoted' => ["BREAK 2\nBREAK .\nBREAK /\n", 'et/ou.no-n', ['et', '/', 'ou', '.', 'no-n']];
        yield 'a hyphen alone' => ['', '-', ['-']];
    }

    /**
     * @param list<string> $parts
     */
    #[DataProvider('breaks')]
    public function testAWordIsCutWhereTheDictionarySays(string $affixes, string $word, array $parts): void
    {
        self::assertSame($parts, HunspellDictionary::fromStrings($affixes, '')->partsOf($word));
    }

    public function testTheFilesAreRead(): void
    {
        $directory = sys_get_temp_dir().'/phil-hunspell-'.bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory.'/en.aff', "SFX S Y 1\nSFX S 0 s .\n");
        file_put_contents($directory.'/en.dic', "1\ndragon/S\n");

        try {
            $dictionary = HunspellDictionary::fromFiles($directory.'/en.aff', $directory.'/en.dic');
        } finally {
            unlink($directory.'/en.aff');
            unlink($directory.'/en.dic');
            rmdir($directory);
        }

        self::assertTrue($dictionary->isKnown('dragons'));
    }

    public function testAMissingAffixFileIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);

        HunspellDictionary::fromFiles(__DIR__, __FILE__);
    }

    public function testTheEncodingIsReadOnlyFromTheStartOfALine(): void
    {
        $dictionary = HunspellDictionary::fromStrings("# not SET KLINGON-1\nSET ISO8859-1\n", "\xE9t\xE9");

        self::assertTrue($dictionary->isKnown('été'));
    }

    public function testTheLinesOfAnOldMacintoshFileAreRead(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX S Y 1\rSFX S 0 s .\r", "2\rchat/S\rchien\r");

        self::assertTrue($dictionary->isKnown('chats'));
        self::assertTrue($dictionary->isKnown('chien'));
    }

    public function testIndentedAffixLinesAreRead(): void
    {
        $dictionary = HunspellDictionary::fromStrings("  TRY ab\n\tSFX S Y 1\n SFX S 0 s .  \n", 'chat/S');

        self::assertSame(['a', 'b'], $dictionary->tryCharacters);
        self::assertTrue($dictionary->isKnown('chats'));
    }

    public function testAPrefixThatDoesNotCombineLetsTheNextOneTry(): void
    {
        $affixes = "PFX A N 1\nPFX A 0 u .\nPFX B Y 1\nPFX B 0 un .\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, 'do/BS');

        self::assertTrue($dictionary->isKnown('undos'));
    }

    public function testASlashInTheFlagsOfAnAffixIsAFlag(): void
    {
        $affixes = "PFX C Y 1\nPFX C 0 re .\nSFX A Y 1\nSFX A 0 s/B/C .\n";

        self::assertTrue(HunspellDictionary::fromStrings($affixes, 'chat/A')->isKnown('rechats'));
    }

    public function testAffixClassesOfTheSameFlagAreKeptApartByKind(): void
    {
        $affixes = "PFX A Y 1\nSFX A Y 1\nPFX A 0 re .\nSFX A 0 s .\nSFX B Y 1\nSFX B 0 x .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, 'do/AB');

        foreach (['redo', 'dos', 'redos', 'dox', 'redox'] as $word) {
            self::assertTrue($dictionary->isKnown($word), $word);
        }
    }

    public function testAHomonymOnlyInCompoundsLeavesTheOthersTheirAffixes(): void
    {
        $dictionary = HunspellDictionary::fromStrings("ONLYINCOMPOUND +\nSFX S Y 1\nSFX S 0 s .\n", "do/+S\ndo/S");

        self::assertTrue($dictionary->isKnown('dos'));
    }

    public function testTheFlagsAreEverythingAfterTheFirstSlash(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX S Y 1\nSFX S 0 s .\n", 'chat/A/S');

        self::assertTrue($dictionary->isKnown('chats'));
    }

    public function testAnEmptyClassLetsTheNextLineDeclareItAgain(): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX S Y 0\nSFX S Y 1\nSFX S 0 s .\n", 'chatY/S');

        self::assertTrue($dictionary->isKnown('chatYs'));
        self::assertFalse($dictionary->isKnown('chat1'));
    }

    public function testAnyHomonymThatMaySuggestTheFormMakesItSuggestible(): void
    {
        $affixes = "NOSUGGEST %\nSFX S Y 1\nSFX S 0 s .\n";
        $dictionary = HunspellDictionary::fromStrings($affixes, "bank/%S\nbank/S");

        self::assertTrue($dictionary->isSuggestible('banks'));
    }

    public function testASpecialFlagWithoutValueMarksNoWord(): void
    {
        $dictionary = HunspellDictionary::fromStrings("FLAG num\nNOSUGGEST\n", "chat\nchien/");

        self::assertTrue($dictionary->isSuggestible('chat'));
        self::assertTrue($dictionary->isSuggestible('chien'));
    }

    public function testLongFlagsAreCountedInCharacters(): void
    {
        $dictionary = HunspellDictionary::fromStrings("FLAG long\nSFX éa Y 1\nSFX éa 0 s .\n", 'chat/Bbéa');

        self::assertTrue($dictionary->isKnown('chats'));
    }

    public function testTheReplacementTableReadsUnderscoresAsSpacesOnBothSides(): void
    {
        $dictionary = HunspellDictionary::fromStrings("REP 1\nREP a_lot alot\n", '');

        self::assertSame([['a lot', 'alot']], $dictionary->replacements);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function conditions(): iterable
    {
        yield 'a bracket of accented letters' => ['[éè]', 'salé', true];
        yield 'a bracket without range' => ['[a-c]', 'xb', false];
        yield 'a bracket keeping the hyphen' => ['[a-c]', 'x-', true];
        yield 'a letter before a bracket' => ['a[bc]', 'xb', false];
        yield 'a letter before a bracket, met' => ['a[bc]', 'ab', true];
        yield 'a literal plus' => ['a+', 'xa', false];
        yield 'any character' => ['.', 'x', true];
    }

    #[DataProvider('conditions')]
    public function testTheConditionIsReadAsHunspellWritesIt(string $condition, string $stem, bool $qualifies): void
    {
        $dictionary = HunspellDictionary::fromStrings("SFX X Y 1\nSFX X 0 q {$condition}\n", "{$stem}/X");

        self::assertSame($qualifies, $dictionary->isKnown($stem.'q'));
    }

    public function testMissingFilesAreRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs(\sprintf('The Hunspell files "%s" and "%s" cannot be read.', __FILE__, __DIR__));

        HunspellDictionary::fromFiles(__FILE__, __DIR__);
    }
}
