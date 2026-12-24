<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit\Hunspell;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\Hunspell\AffixRule;
use Phil\Dictionary\Hunspell\HunspellDictionary;
use Phil\Dictionary\Hunspell\HunspellSpeller;
use Phil\Dictionary\Hunspell\WordBreaks;
use Phil\Dictionary\ProjectLexicon;
use Phil\Dictionary\SpellCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HunspellSpeller::class)]
#[CoversClass(HunspellDictionary::class)]
#[CoversClass(AffixRule::class)]
#[CoversClass(WordBreaks::class)]
final class HunspellSpellerTest extends TestCase
{
    private const string AFFIXES = <<<'AFF_WRAP'
        # A dictionary of a few English words, written for these tests.
        SET UTF-8
        TRY esianrtolcdugmphbyfvkwz
        REP 3
        REP f ph
        REP ^ph f
        REP z$ s
        FORBIDDENWORD !
        NOSUGGEST %
        NEEDAFFIX *
        ONLYINCOMPOUND +
        KEEPCASE K

        PFX R Y 1
        PFX R 0 re .

        SFX S Y 4
        SFX S 0 s [^sy]
        SFX S 0 s [aeiou]y
        SFX S y ies [^aeiou]y
        SFX S 0 es s

        SFX D N 1
        SFX D 0 ed/S [^e]
        AFF_WRAP;

    private const string WORDS = <<<'DIC'
        9
        dragon/S po:noun
        play/RSD
        city/S	st:city
        foo/*S
        damn/%
        Paris
        phone/S
        draggon/!
        bus/S
        compound/+
        and\/or
        elephant
        sofa
        élan/S
        Жук
        NASA
        DIC;

    private HunspellSpeller $speller;

    protected function setUp(): void
    {
        $this->speller = new HunspellSpeller(['en' => HunspellDictionary::fromStrings(self::AFFIXES, self::WORDS)]);
    }

    public function testAStemAndTheFormsItsAffixesGiveAreKnown(): void
    {
        foreach (['dragon', 'dragons', 'cities', 'city', 'buses', 'play', 'plays', 'played', 'replay', 'replays', 'foos', 'damn', 'Paris', 'and/or'] as $word) {
            self::assertTrue($this->speller->isKnown($word, 'en-CA'), $word);
        }
        foreach (['citys', 'buss', 'replayed', 'playeds', 'reed', 'foo', 'draggon', 'compound', 'dragonss', 'paris', 'and', 'ies', 's', ''] as $word) {
            self::assertFalse($this->speller->isKnown($word, 'en'), $word);
        }
    }

    public function testAWordIsKnownCapitalizedOrInCapitals(): void
    {
        foreach (['Dragon', 'DRAGONS', ' Replays ', 'PARIS'] as $word) {
            self::assertTrue($this->speller->isKnown($word, 'en'), $word);
        }
        foreach (['dRAGON', 'DrAgon'] as $word) {
            self::assertFalse($this->speller->isKnown($word, 'en'), $word);
        }
    }

    public function testTheCandidatesComeFromTheReplacementsThenOneEditAway(): void
    {
        self::assertSame(['dragon'], $this->speller->candidates('dargon', 'en', 5));
        self::assertSame(['phone'], $this->speller->candidates('fone', 'en', 5));
        self::assertSame(['foos'], $this->speller->candidates('phoos', 'en', 1));
        self::assertSame(['dragons', 'dragon'], $this->speller->candidates('dragonz', 'en', 2));
        self::assertSame(['dragons'], $this->speller->candidates('dragonz', 'en', 1));
        self::assertSame(['dragons', 'dragon'], $this->speller->candidates('dragonz', 'en', 5));
        self::assertSame(['dragon'], $this->speller->candidates('drgon', 'en', 5));
        self::assertSame(['plays', 'play'], $this->speller->candidates('plasy', 'en', 5));
        self::assertSame([], $this->speller->candidates('xyzzy', 'en', 5));
    }

    public function testTheCandidatesAreWrittenInTheCaseOfTheTypedWord(): void
    {
        self::assertSame(['Dragon'], $this->speller->candidates('Dargon', 'en', 5));
        self::assertSame(['DRAGON'], $this->speller->candidates('DARGON', 'en', 5));
        self::assertSame(['dragon'], $this->speller->candidates('dArgon', 'en', 5));
        self::assertSame(['Paris'], $this->speller->candidates('paris', 'en', 5));
        self::assertSame(['Paris'], $this->speller->candidates('paros', 'en', 5));
        self::assertSame(['Paris'], $this->speller->candidates('Paros', 'en', 5));
    }

    public function testAWordMarkedNoSuggestOrForbiddenIsNeverACandidate(): void
    {
        self::assertSame([], $this->speller->candidates('damm', 'en', 5));
        self::assertNotContains('draggon', $this->speller->candidates('dragon', 'en', 5));
        self::assertSame(['foos'], $this->speller->candidates('foo', 'en', 5));
    }

    public function testTheTypedWordIsKeptBesideTheCandidates(): void
    {
        $check = new SpellCheck($this->speller, new ProjectLexicon('Dargon'));

        self::assertTrue($check->check('Dargon', 'en')->isKnown);
        $suggestions = new SpellCheck($this->speller)->check('Dargon', 'en');
        self::assertSame(['Dargon', ['Dragon']], [$suggestions->choose(), $suggestions->candidates]);
    }

    public function testALanguageWithoutDictionaryKnowsNothing(): void
    {
        self::assertFalse($this->speller->isKnown('dragon', 'fr'));
        self::assertSame([], $this->speller->candidates('dargon', 'fr', 5));
        self::assertSame([], $this->speller->candidates(' ', 'en', 5));
        self::assertFalse($this->speller->isKnown("drag\xFFon", 'en'));
        self::assertSame([], $this->speller->candidates("drag\xFFon", 'en', 5));
    }

    public function testTheReplacementsMatchWithinTheWordUnlessAnchored(): void
    {
        self::assertSame(['elephant'], $this->speller->candidates('elefant', 'en', 5));
        self::assertSame([], $this->speller->candidates('sopha', 'en', 5));
    }

    public function testCaseIsFoldedBeyondAscii(): void
    {
        self::assertSame(['ÉLAN'], $this->speller->candidates('ÉLAM', 'en', 5));
        self::assertSame(['Élans'], $this->speller->candidates('Élanz', 'en', 1));
        self::assertTrue($this->speller->isKnown('ÉLANS', 'en'));
        self::assertTrue($this->speller->isKnown('ЖУК', 'en'));
        self::assertFalse($this->speller->isKnown('жук', 'en'));
        self::assertTrue($this->speller->isKnown('NASA', 'en'));
        self::assertSame(['élan'], $this->speller->candidates('léan', 'en', 5));
        self::assertSame(['élan'], $this->speller->candidates('éLAM', 'en', 5));
    }

    public function testTheTypedWordIsTrimmedButNeverItsOwnCandidate(): void
    {
        self::assertSame(['dragon'], $this->speller->candidates(' dargon ', 'en', 5));
        self::assertNotContains('Paris', $this->speller->candidates('Paris', 'en', 5));
    }

    public function testTheEditsComeInTheirOrder(): void
    {
        $affixes = "TRY gtbs\nREP 3\nREP z$ s\nREP .o qq\nREP x x\n";
        $speller = new HunspellSpeller(['en' => HunspellDictionary::fromStrings($affixes, "go\no\nd\ndot\ntdo\ndto\nqq\nasb\nbzb\na")]);

        self::assertSame(['go', 'o', 'd', 'tdo', 'dto', 'dot'], $speller->candidates('do', 'en', 10));
        self::assertSame(['bzb', 'asb'], $speller->candidates('azb', 'en', 10));
    }

    public function testACandidateOfAWordWithoutCaseIsWrittenAsListed(): void
    {
        $speller = new HunspellSpeller(['en' => HunspellDictionary::fromStrings('TRY a', 'a')]);

        self::assertSame(['a'], $speller->candidates('4', 'en', 5));
    }

    public function testATypographicApostropheAndACombiningAccentAreRead(): void
    {
        $speller = new HunspellSpeller(['en' => HunspellDictionary::fromStrings("TRY é\nICONV 1\nICONV ’ '\n", "don't\ncafe\u{301}\n")]);

        self::assertTrue($speller->isKnown('don’t', 'en'));
        self::assertTrue($speller->isKnown("cafe\u{301}", 'en'));
        self::assertTrue($speller->isKnown("caf\u{E9}", 'en'));
        self::assertSame(["caf\u{E9}"], $speller->candidates("cafe\u{301}e\u{301}", 'en', 1));
        self::assertSame(["don't"], $speller->candidates('donn’t', 'en', 1));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function brokenWords(): iterable
    {
        yield 'both parts known' => ['dit-il', true];
        yield 'the case of each part' => ['Dit-IL', true];
        yield 'a part unknown' => ['dit-xq', false];
        yield 'the first part unknown' => ['xq-il', false];
        yield 'a part that holds the hyphen' => ['va-t-en-il', true];
        yield 'a forbidden whole' => ['il-dit', false];
        yield 'ten hyphens' => [str_repeat('il-', 10).'il', true];
        yield 'eleven hyphens' => [str_repeat('il-', 11).'il', false];
    }

    #[DataProvider('brokenWords')]
    public function testAnUnknownWordIsKnownByItsParts(string $word, bool $isKnown): void
    {
        $speller = new HunspellSpeller(['fr' => HunspellDictionary::fromStrings("FORBIDDENWORD !\n", "dit\nil\nva-t-en\nil-dit/!\n")]);

        self::assertSame($isKnown, $speller->isKnown($word, 'fr'));
    }

    public function testAWordLongerThanAnyWordHasNoCandidate(): void
    {
        $speller = new HunspellSpeller(['fr' => HunspellDictionary::fromStrings("TRY é\n", str_repeat('é', 63)."\n".str_repeat('é', 64)."\n")]);

        self::assertSame([str_repeat('é', 64)], $speller->candidates(str_repeat('é', 63).'a', 'fr', 1));
        self::assertSame([], $speller->candidates(str_repeat('é', 64).'a', 'fr', 1));
    }

    public function testACandidateLimitUnderOneIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('At least one candidate is asked for; got 0.');

        $this->speller->candidates('dargon', 'en', 0);
    }

    public function testADictionaryKeyThatIsNotALanguageIsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);

        new HunspellSpeller(['english' => HunspellDictionary::fromStrings('', '')]);
    }
}
