<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use LogicException;
use Phil\GlossaryBundle\Application\Matching\Hit;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Tests\Unit\Fixture\Entries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(TermMatcher::class)]
#[CoversClass(Hit::class)]
final class TermMatcherTest extends TestCase
{
    /**
     * @return list<array{string, int, string}> slug, offset, text
     */
    private function found(TermMatcher $matcher, string $text): array
    {
        return array_map(static fn (Hit $hit): array => [$hit->entry->slug->value, $hit->offset, $hit->text], $matcher->find($text));
    }

    public function testTheLongestSpellingWinsWhereTwoStartTogether(): void
    {
        $text = 'Vérifiez l’ISBN-13 avant de saisir l’ISBN.';

        self::assertSame([['isbn-13', 14, 'ISBN-13'], ['isbn', 42, 'ISBN']], $this->found(TermMatcher::linking(Entries::library()), $text));
    }

    public function testTheOrderOfTheEntriesChangesNothing(): void
    {
        $text = 'Vérifiez l’ISBN-13 avant de saisir l’ISBN, ou les ISBNs.';

        self::assertSame(
            $this->found(TermMatcher::linking(Entries::library()), $text),
            $this->found(TermMatcher::linking(array_reverse(Entries::library())), $text),
        );
    }

    /**
     * @return iterable<string, array{string, list<array{string, int, string}>}>
     */
    public static function texts(): iterable
    {
        yield 'case does not count' => ['an isbn', [['isbn', 3, 'isbn']]];
        yield 'plural spelling' => ['two ISBNs', [['isbn', 4, 'ISBNs']]];
        yield 'not inside a word' => ['ISBNx xISBN ISBN_1 ISBN2', []];
        yield 'not before a combining mark' => ["ISBN\u{0301}", []];
        yield 'before punctuation' => ['(ISBN)', [['isbn', 1, 'ISBN']]];
        yield 'not inside an entity name' => ['&isbn;', []];
        yield 'not after a number sign' => ['#ISBN', []];
        yield 'case counts' => ['BANQ banq BAnQ', [['banq', 10, 'BAnQ']]];
        yield 'ampersand as entity' => ['R&amp;D and R&#38;D and R&#x26;D', [['r-d', 0, 'R&amp;D'], ['r-d', 12, 'R&#38;D'], ['r-d', 24, 'R&#x26;D']]];
        yield 'raw ampersand is not text' => ['R&D', []];
        yield 'hyphen variants' => ["ISBN\u{2011}13", [['isbn-13', 0, "ISBN\u{2011}13"]]];
        yield 'nothing' => ['', []];
        yield 'not valid UTF-8' => ["ISBN \xFF", []];
    }

    /**
     * @param list<array{string, int, string}> $expected
     */
    #[DataProvider('texts')]
    public function testWhatIsFound(string $text, array $expected): void
    {
        self::assertSame($expected, $this->found(TermMatcher::linking(Entries::library()), $text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function spaces(): iterable
    {
        yield 'space' => ['open access'];
        yield 'several spaces' => ["open \n access"];
        yield 'no-break space' => ["open\u{00A0}access"];
        yield 'narrow no-break space' => ["open\u{202F}access"];
        yield 'entity' => ['open&nbsp;access'];
        yield 'decimal entity' => ['open&#160;access'];
        yield 'hexadecimal entity' => ['open&#xA0;access'];
    }

    #[DataProvider('spaces')]
    public function testASpaceMatchesAnyWhiteSpace(string $text): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create(null, 'Open access', 'Free to read.')]);

        self::assertSame([['open-access', 0, $text]], $this->found($matcher, $text));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function decomposed(): iterable
    {
        yield 'the first letter' => ["une E\u{301}cole", 4, "E\u{301}cole"];
        yield 'another case' => ["une e\u{301}cole", 4, "e\u{301}cole"];
        yield 'composed' => ['une École', 4, 'École'];
        yield 'the second word' => ["libre acce\u{300}s", 0, "libre acce\u{300}s"];
        yield 'a case that counts' => ["la Que\u{301}bec", 3, "Que\u{301}bec"];
        yield 'two accents on a letter' => ["pho\u{302}\u{309}", 0, "pho\u{302}\u{309}"];
        yield 'with an entity' => ["libre&nbsp;acce\u{300}s", 0, "libre&nbsp;acce\u{300}s"];
        yield 'after a decomposed word' => ["e\u{301}te\u{301} École", 8, 'École'];
        yield 'a leading mark' => [".e\u{301}cole", 0, ".e\u{301}cole"];
    }

    #[DataProvider('decomposed')]
    public function testADecomposedTextIsFoundWhereItStands(string $text, int $offset, string $found): void
    {
        self::assertSame([[$offset, $found]], array_map(static fn (Hit $hit): array => [$hit->offset, $hit->text], $this->accented()->find($text)));
    }

    #[DataProvider('otherAccents')]
    public function testAccentsCountInADecomposedText(string $text): void
    {
        self::assertSame([], $this->accented()->find($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherAccents(): iterable
    {
        yield 'an accent more' => ["cote\u{301}"];
        yield 'another accent' => ["co\u{302}te"];
        yield 'no accent' => ['ecole'];
        yield 'another accent on the first letter' => ["e\u{300}cole"];
        yield 'another case where it counts' => ["que\u{301}bec"];
    }

    private function accented(): TermMatcher
    {
        return TermMatcher::linking([
            GlossaryEntry::create('ecole', 'École', 'A school.'),
            GlossaryEntry::create('dot-ecole', '.école', 'A domain.'),
            GlossaryEntry::create('libre-acces', 'libre accès', 'Free to read.'),
            GlossaryEntry::create('quebec', 'Québec', 'A city.', caseSensitive: true),
            GlossaryEntry::create('pho', 'phổ', 'A soup.'),
            GlossaryEntry::create('cote', 'cote', 'A mark.'),
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function apostrophes(): iterable
    {
        yield 'straight' => ["l'ours"];
        yield 'curly' => ['l’ours'];
        yield 'named entity' => ['l&apos;ours'];
        yield 'right quote entity' => ['l&rsquo;ours'];
        yield 'decimal entity' => ['l&#39;ours'];
        yield 'padded decimal entity' => ['l&#039;ours'];
        yield 'hexadecimal entity' => ['l&#x27;ours'];
        yield 'curly decimal entity' => ['l&#8217;ours'];
        yield 'curly hexadecimal entity' => ['l&#x2019;ours'];
    }

    #[DataProvider('apostrophes')]
    public function testAnApostropheMatchesItsForms(string $text): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create('ours', 'l’ours', 'The bear.')]);

        self::assertSame([['ours', 0, $text]], $this->found($matcher, $text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function specials(): iterable
    {
        yield 'less-than' => ['a<b', 'a&lt;b'];
        yield 'less-than decimal' => ['a<b', 'a&#60;b'];
        yield 'less-than hexadecimal' => ['a<b', 'a&#x3C;b'];
        yield 'greater-than' => ['a>b', 'a>b'];
        yield 'greater-than entity' => ['a>b', 'a&gt;b'];
        yield 'greater-than decimal' => ['a>b', 'a&#62;b'];
        yield 'greater-than hexadecimal' => ['a>b', 'a&#x3e;b'];
        yield 'quote' => ['"a"', '"a"'];
        yield 'quote entity' => ['"a"', '&quot;a&quot;'];
        yield 'quote decimal' => ['"a"', '&#34;a&#034;'];
        yield 'quote hexadecimal' => ['"a"', '&#x22;a&#x22;'];
        yield 'regular expression characters' => ['C++ (x)', 'C++ (x)'];
        yield 'delimiter' => ['a~b', 'a~b'];
    }

    #[DataProvider('specials')]
    public function testSpecialCharactersMatchTheirEntities(string $spelling, string $text): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create('t', $spelling, 'A term.')]);

        self::assertSame([['t', 0, $text]], $this->found($matcher, $text));
    }

    public function testAccentsCount(): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create(null, 'côte', 'A coast.')]);

        self::assertSame([['cote', 8, 'CÔTE']], $this->found($matcher, 'cote ou CÔTE'));
    }

    public function testTermsThatDoNotLinkOnTheirOwnAreLeftOut(): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create(null, 'Book', 'Pages.', autoLink: false)]);

        self::assertTrue($matcher->isEmpty());
        self::assertSame([], $matcher->find('A book.'));
        self::assertFalse(TermMatcher::linking(Entries::library())->isEmpty());
    }

    public function testASpellingClaimedTwiceGoesToTheFirstSlug(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('zebra', 'Crossing', 'Stripes.'),
            GlossaryEntry::create('alpha', 'crossing', 'A start.'),
        ]);

        self::assertSame([['alpha', 0, 'CROSSING']], $this->found($matcher, 'CROSSING'));
    }

    public function testACaseSensitiveSpellingAndAnotherOneDifferingInCaseAreBothKept(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('agency', 'NASA', 'Space.', caseSensitive: true),
            GlossaryEntry::create('nasa-word', 'nasa', 'A word.'),
        ]);

        self::assertSame([['agency', 0, 'NASA'], ['nasa-word', 5, 'Nasa']], $this->found($matcher, 'NASA Nasa'));
    }

    public function testTheSpellingsToCorrectCompareAsWritten(): void
    {
        $matcher = TermMatcher::correcting(Entries::library());

        self::assertSame([['banq', 0, 'BANQ'], ['banq', 10, 'Banq']], $this->found($matcher, 'BANQ BAnQ Banq banq'));
        self::assertTrue(TermMatcher::correcting([GlossaryEntry::create(null, 'Book', 'Pages.')])->isEmpty());
    }

    public function testAThousandsOfTermsGlossaryCompilesIntoSeveralExpressions(): void
    {
        $entries = [];

        for ($i = 0; $i < 3000; ++$i) {
            $entries[] = GlossaryEntry::create('term-'.$i, 'Term number '.$i, 'Definition '.$i.'.', ['term n° '.$i]);
        }

        $entries[] = GlossaryEntry::create('term', 'Term', 'A word.');
        $matcher = TermMatcher::linking($entries);
        $text = 'Term number 2999, then term n° 7, Term number 12 and a term number.';

        self::assertSame([
            ['term-2999', 0, 'Term number 2999'],
            ['term-7', 23, 'term n° 7'],
            ['term-12', 35, 'Term number 12'],
            ['term', 56, 'term'],
        ], $this->found($matcher, $text));
    }

    public function testAcrossExpressionsTheLongestOfTwoAtTheSamePlaceWins(): void
    {
        $entries = [GlossaryEntry::create('short', 'Short', 'Short.')];

        for ($i = 0; $i < 600; ++$i) {
            $entries[] = GlossaryEntry::create('long-'.$i, 'Short and long word '.$i, 'Long.');
        }

        self::assertSame([['long-599', 0, 'Short and long word 599'], ['short', 24, 'short']], $this->found(TermMatcher::linking($entries), 'Short and long word 599 short'));
    }

    public function testAHitKnowsItsLength(): void
    {
        $hit = new Hit(Entries::library()[0], 3, 'ISBN');

        self::assertSame(4, $hit->length());
        self::assertSame(2, new Hit(Entries::library()[0], 0, 'é')->length());
    }

    public function testASpellingBeforeANonWordCharacterIsFoundAtTheStartOfTheText(): void
    {
        self::assertSame([['isbn', 0, 'ISBN']], $this->found(TermMatcher::linking(Entries::library()), 'ISBN #'));
        self::assertSame([['isbn', 0, 'ISBN']], $this->found(TermMatcher::linking(Entries::library()), 'ISBN &'));
    }

    public function testAnExpressionIsEndedByTheWordBoundary(): void
    {
        $matcher = TermMatcher::linking(Entries::library());

        self::assertSame([['isbn', 0, 'ISBN']], $this->found($matcher, 'ISBN-13x'));
        self::assertSame([['isbn-13', 0, 'ISBN-13'], ['isbn', 9, 'ISBN']], $this->found($matcher, 'ISBN-13, ISBN-13x'));
    }

    public function testAccentedCapitalsOfTheFirstWordAreFoldedWithTheirCase(): void
    {
        $matcher = TermMatcher::linking([GlossaryEntry::create('summer', 'Été', 'Warm.')]);

        self::assertSame([['summer', 3, 'été'], ['summer', 15, 'ÉTÉ']], $this->found($matcher, 'un été et un ÉTÉ'));
    }

    public function testTheLongerSpellingInCharactersIsTriedFirstWhateverItsBytes(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('curly', 'A’B’C', 'Three letters.'),
            GlossaryEntry::create('long', "A'B'C D", 'Four.'),
        ]);

        self::assertSame([['long', 0, "A'B'C D"]], $this->found($matcher, "A'B'C D"));
    }

    public function testTheSameSpellingOfTwoTermsGoesToTheFirstSlugWhateverTheCase(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('b', 'Nasa', 'Insensitive.'),
            GlossaryEntry::create('a', 'Nasa', 'Sensitive.', caseSensitive: true),
        ]);

        self::assertSame([['a', 0, 'Nasa']], $this->found($matcher, 'Nasa'));
        self::assertSame([['b', 0, 'NASA']], $this->found($matcher, 'NASA'));
    }

    public function testASensitiveSpellingAndAnInsensitiveOneOfTheSameKeyAreBothKept(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('a-sens', 'nasa', 'Sensitive.', caseSensitive: true),
            GlossaryEntry::create('b-insens', 'NASA', 'Insensitive.'),
        ]);

        self::assertSame([['b-insens', 0, 'NASA']], $this->found($matcher, 'NASA'));
    }

    public function testSpellingsThatStartWithNeitherALetterNorADigitAreFoundAmongTheOthers(): void
    {
        $matcher = TermMatcher::linking([
            GlossaryEntry::create('isbn', 'ISBN', 'A book.'),
            GlossaryEntry::create('dotnet', '.NET', 'A platform.'),
            GlossaryEntry::create('visual', 'Visual .NET', 'A tool.'),
        ]);

        self::assertSame(
            [['dotnet', 4, '.NET'], ['isbn', 14, 'ISBN'], ['dotnet', 22, '.NET'], ['dotnet', 30, '.NET']],
            $this->found($matcher, 'Use .NET then ISBN or .NET or .NET'),
        );
        self::assertSame([['visual', 0, 'Visual .NET'], ['dotnet', 16, '.NET']], $this->found($matcher, 'Visual .NET and .NET'));
        self::assertSame([['visual', 4, 'Visual .NET'], ['isbn', 17, 'ISBN']], $this->found($matcher, 'See Visual .NET, ISBN'));
    }

    public function testAcrossExpressionsOfLeadingSpellingsTheLongestAtTheSamePlaceWins(): void
    {
        $entries = [GlossaryEntry::create('short', '.Short', 'Short.')];

        for ($i = 0; $i < 700; ++$i) {
            $entries[] = GlossaryEntry::create('long-'.$i, '.Short and long word '.$i, 'Long.');
        }

        self::assertSame(
            [['long-599', 0, '.Short and long word 599'], ['short', 25, '.Short']],
            $this->found(TermMatcher::linking($entries), '.Short and long word 599 .Short'),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function marks(): iterable
    {
        yield 'none' => [null];
        yield 'not a number' => ['x1'];
        yield 'a number then more' => ['1x'];
        yield 'a number then a new line' => ["1\n"];
        yield 'an integer' => [5];
    }

    #[DataProvider('marks')]
    public function testAMatchWithoutAMarkIsRefused(mixed $mark): void
    {
        $this->expectException(LogicException::class);
        new ReflectionMethod(TermMatcher::class, 'mark')->invoke(TermMatcher::linking(Entries::library()), ['MARK' => $mark]);
    }

    public function testTheMarkOfAMatchIsItsIndex(): void
    {
        self::assertSame(12, new ReflectionMethod(TermMatcher::class, 'mark')->invoke(TermMatcher::linking(Entries::library()), ['MARK' => '12']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function starts(): iterable
    {
        yield 'first words' => ['w.'];
        yield 'leading' => ['.w'];
    }

    #[DataProvider('starts')]
    public function testAnExpressionHoldsAtMostTheChunkOfBytesAndIsCutOnlyWhenTheNextAlternativeWouldNotFit(string $start): void
    {
        $limit = new ReflectionClassConstant(TermMatcher::class, 'CHUNK_BYTES')->getValue();
        $others = [];

        for ($i = 0; $i < 470; ++$i) {
            $others[] = GlossaryEntry::create('o-'.$i, $start.str_pad((string) $i, 38, 'x', \STR_PAD_LEFT), 'Other.');
        }

        $cuts = 0;

        foreach ([227, 228, 229, 453, 454, 455] as $count) {
            for ($length = 1; $length < 38; ++$length) {
                $entries = [...\array_slice($others, 0, $count), GlossaryEntry::create('tuned', $start.str_repeat('t', $length), 'Tuned.')];
                $expressions = $this->expressions(TermMatcher::linking($entries), 'w.' === $start);

                foreach ($expressions as $index => $alternatives) {
                    $joined = \strlen(implode('|', $alternatives));
                    self::assertLessThanOrEqual($limit, $joined, \sprintf('%d, %d: expression %d', $count, $length, $index));

                    if (isset($expressions[$index + 1])) {
                        ++$cuts;
                        self::assertGreaterThan($limit, $joined + 1 + \strlen($expressions[$index + 1][0]), \sprintf('%d, %d: cut %d', $count, $length, $index));
                    }
                }
            }
        }

        self::assertGreaterThan(100, $cuts);
    }

    /**
     * @return list<list<string>> the alternatives of each expression, in order
     */
    private function expressions(TermMatcher $matcher, bool $firstWords): array
    {
        $property = new ReflectionProperty(TermMatcher::class, $firstWords ? 'byFirstWord' : 'leading');
        $value = $property->getValue($matcher);
        self::assertIsArray($value);
        $expressions = $firstWords ? $value['w'] : $value;
        self::assertIsArray($expressions);
        $start = $firstWords ? '\G' : $this->pattern('BEFORE');
        $after = $this->pattern('AFTER');
        $alternatives = [];

        foreach ($expressions as $expression) {
            self::assertIsString($expression);
            $prefix = '~'.$start.'(?:';
            $suffix = ')'.$after.'~iu';
            self::assertStringStartsWith($prefix, $expression);
            self::assertStringEndsWith($suffix, $expression);
            $alternatives[] = explode('|', substr($expression, \strlen($prefix), -\strlen($suffix)));
        }

        return $alternatives;
    }

    private function pattern(string $constant): string
    {
        $value = new ReflectionClassConstant(TermMatcher::class, $constant)->getValue();
        self::assertIsString($value);

        return $value;
    }
}
