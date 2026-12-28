<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Application;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\IcuPluralText;
use Phil\TranslationUi\Application\PluralPreview;
use Phil\TranslationUi\Domain\ValueObject\PluralRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(PluralPreview::class)]
#[CoversClass(IcuPluralText::class)]
#[CoversClass(PluralRow::class)]
final class PluralPreviewTest extends TestCase
{
    private const string ALL = '{n, plural, zero {# zero} one {# one} two {# two} few {# few} many {# many} other {# other}}';

    /**
     * @param array<int, array{string, string}> $expected the form and the text, by the place of the number
     */
    #[DataProvider('languages')]
    public function testEachNumberTakesTheFormOfTheLanguage(string $language, string $message, array $expected): void
    {
        $rows = new PluralPreview()->rows($message, LanguageTag::of($language), true);

        self::assertCount(11, $rows);

        foreach ($expected as $place => [$category, $text]) {
            self::assertSame([$category, $text], [$rows[$place]->category, $rows[$place]->text], $rows[$place]->number);
        }
    }

    /**
     * The places: 0, 1, 1.0, 1.5, 2, 3, 5, 11, 21, 100 and a million.
     *
     * @return iterable<string, array{string, string, array<int, array{string, string}>}>
     */
    public static function languages(): iterable
    {
        yield 'English: 1.0 is not 1' => ['en', '{count, plural, one {# star} other {# stars}}', [0 => ['other', '0 stars'], 1 => ['one', '1 star'], 2 => ['other', '1.0 stars'], 3 => ['other', '1.5 stars'], 4 => ['other', '2 stars'], 10 => ['other', '1,000,000 stars']]];

        yield 'French: 1.5 is singular, a million has its form' => ['fr', '{n, plural, one {# point} many {# de points} other {# points}}', [0 => ['one', '0 point'], 2 => ['one', '1,0 point'], 3 => ['one', '1,5 point'], 4 => ['other', '2 points'], 10 => ['many', "1\u{202F}000\u{202F}000 de points"]]];

        yield 'Polish' => ['pl', self::ALL, [0 => ['many', '0 many'], 1 => ['one', '1 one'], 2 => ['other', '1,0 other'], 4 => ['few', '2 few'], 6 => ['many', '5 many'], 8 => ['many', '21 many']]];

        yield 'Arabic: 1.0 is 1' => ['ar', self::ALL, [0 => ['zero', '0 zero'], 1 => ['one', '1 one'], 2 => ['one', '1.0 one'], 4 => ['two', '2 two'], 5 => ['few', '3 few'], 7 => ['many', '11 many'], 9 => ['other', '100 other']]];

        yield 'Welsh' => ['cy', self::ALL, [0 => ['zero', '0 zero'], 4 => ['two', '2 two'], 5 => ['few', '3 few'], 6 => ['other', '5 other']]];
    }

    public function testTheNumbersAreWrittenAsTheLanguageWritesThem(): void
    {
        $rows = new PluralPreview()->rows(self::ALL, LanguageTag::of('fr-CA'), true);

        self::assertSame(['0', '1', '1,0', '1,5', '2', '3', '5', '11', '21', '100', "1\u{A0}000\u{A0}000"], array_map(static fn (PluralRow $row): string => $row->number, $rows));
    }

    /**
     * What the site shows for 1.0: without the number in it, the message gives the same text as for 1.
     */
    public function testAMessageThatDoesNotWriteItsNumberKeepsTheTextOfOne(): void
    {
        $rows = new PluralPreview()->rows('{count, plural, one {One star} other {Many stars}}', LanguageTag::of('en'), true);

        self::assertSame(['other', 'One star'], [$rows[2]->category, $rows[2]->text]);
    }

    public function testTheOtherArgumentsStayAsTheyAre(): void
    {
        $rows = new PluralPreview()->rows('{name} has {count, plural, one {# star} other {# stars}}', LanguageTag::of('en'), true);

        self::assertSame('{name} has 1.0 stars', $rows[2]->text);
    }

    public function testRanksHaveTheirOwnFormsAndNoDecimals(): void
    {
        $rows = new PluralPreview()->rows('{n, selectordinal, one {#st} two {#nd} few {#rd} other {#th}}', LanguageTag::of('en'), true);

        self::assertSame([['0', 'other', '0th'], ['1', 'one', '1st'], ['2', 'two', '2nd'], ['3', 'few', '3rd'], ['5', 'other', '5th'], ['11', 'other', '11th'], ['21', 'one', '21st'], ['100', 'other', '100th'], ['1,000,000', 'other', '1,000,000th']], array_map(static fn (PluralRow $row): array => [$row->number, $row->category, $row->text], $rows));
    }

    public function testAMessageThatCannotBeFormattedSaysSo(): void
    {
        $rows = new PluralPreview()->rows('{n, plural, one {# star}}', LanguageTag::of('en'), true);

        self::assertCount(11, $rows);
        self::assertNull($rows[0]->text);
        self::assertSame('other', $rows[0]->category);
    }

    public function testTheFormatOfSymfony(): void
    {
        $rows = new PluralPreview()->rows('One star|%count% stars', LanguageTag::of('en'), false);
        self::assertSame(['0 stars', 'One star', 'One star', '1.5 stars'], array_map(static fn (PluralRow $row): ?string => $row->text, \array_slice($rows, 0, 4)));

        $rows = new PluralPreview()->rows('{0} None|{1} One|]1,10] %count% stars', LanguageTag::of('en'), false);
        self::assertSame(['None', 'One', '2 stars', null], [$rows[0]->text, $rows[1]->text, $rows[4]->text, $rows[7]->text]);

        $rows = new PluralPreview()->rows('%count% étoile|%count% étoiles', LanguageTag::of('fr-CA'), false);
        self::assertSame(['0 étoile', '1.5 étoile', '2 étoiles'], [$rows[0]->text, $rows[3]->text, $rows[4]->text]);
    }

    #[DataProvider('singles')]
    public function testAMessageWithoutPluralHasNoRow(string $message, bool $isIcu): void
    {
        self::assertSame([], new PluralPreview()->rows($message, LanguageTag::of('en'), $isIcu));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function singles(): iterable
    {
        yield 'a text' => ['Hello', true];
        yield 'a choice of words' => ['{g, select, f {she} other {they}}', true];
        yield 'the format of Symfony in a message of ICU' => ['One|%count% many', true];
        yield 'a bar without a count' => ['Yes|No', false];
        yield 'a count without forms' => ['%count% stars', false];
        yield 'the format of ICU in a message of Symfony' => ['{n, plural, one {a} other {b}}', false];
    }

    #[DataProvider('messages')]
    public function testTheNumbersAreWrittenWithTheirDecimals(string $message, string $expected): void
    {
        self::assertSame($expected, IcuPluralText::withDecimals($message, 1));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function messages(): iterable
    {
        yield 'two forms' => ['{n, plural, one {# a} other {# b #}}', '{n, plural, one {{n, number,0.0} a} other {{n, number,0.0} b {n, number,0.0}}}'];
        yield 'outside a plural' => ['# {n} #1', '# {n} #1'];
        yield 'after a plural' => ['{n, plural, other {#}} #', '{n, plural, other {{n, number,0.0}}} #'];
        yield 'an apostrophe' => ["{n, plural, other {l'or, #}}", "{n, plural, other {l'or, {n, number,0.0}}}"];
        yield 'two apostrophes' => ["{n, plural, other {l''or, #}}", "{n, plural, other {l''or, {n, number,0.0}}}"];
        yield 'two apostrophes before a number' => ["{n, plural, other {''#}}", "{n, plural, other {''{n, number,0.0}}}"];
        yield 'a quoted number' => ["{n, plural, other {'#' #}}", "{n, plural, other {'#' {n, number,0.0}}}"];
        yield 'a quoted brace' => ["{n, plural, other {'{' # '}' #}}", "{n, plural, other {'{' {n, number,0.0} '}' {n, number,0.0}}}"];
        yield 'a quoted bar' => ["{n, plural, other {'|#' #}}", "{n, plural, other {'|#' {n, number,0.0}}}"];
        yield 'an apostrophe before a number outside a plural' => ["'# {n, plural, other {#}}", "'# {n, plural, other {{n, number,0.0}}}"];
        yield 'quoted outside a plural' => ["'{n, plural, other {#}}'", "'{n, plural, other {#}}'"];
        yield 'a quote never closed' => ["{n, plural, other {# '{ #}}", "{n, plural, other {{n, number,0.0} '{ #}}"];
        yield 'a choice in a plural' => ['{n, plural, other {{g, select, other {#}} #}}', '{n, plural, other {{g, select, other {#}} {n, number,0.0}}}'];
        yield 'a plural in a choice' => ['{g, select, other {# {n, plural, other {#}}}}', '{g, select, other {# {n, plural, other {{n, number,0.0}}}}}'];
        yield 'a plural in a plural' => ['{a, plural, other {# {b, plural, other {#}} #}}', '{a, plural, other {{a, number,0.0} {b, plural, other {{b, number,0.0}}} {a, number,0.0}}}'];
        yield 'an offset' => ['{n, plural, offset:1 =0 {#} other {#}}', '{n, plural, offset:1 =0 {#} other {#}}'];
        yield 'an offset without space' => ['{n,plural,offset:1 other{#}}', '{n,plural,offset:1 other{#}}'];
        yield 'ranks' => ['{n, selectordinal, other {#}}', '{n, selectordinal, other {#}}'];
        yield 'an exact number' => ['{n, plural, =1 {#} other {#}}', '{n, plural, =1 {{n, number,0.0}} other {{n, number,0.0}}}'];
        yield 'another argument' => ['{n, plural, other {{d, date, short} #}}', '{n, plural, other {{d, date, short} {n, number,0.0}}}'];
        yield 'one brace too many' => ['{n, plural, other {#}}} # {n, plural, other {#}}', '{n, plural, other {{n, number,0.0}}}} # {n, plural, other {{n, number,0.0}}}'];
        yield 'a message cut short' => ['{n, plural, other {#', '{n, plural, other {{n, number,0.0}'];
        yield 'an argument cut short' => ['{n, plural, other {{na', '{n, plural, other {{na'];
        yield 'cases cut short' => ['{n, plural, other ', '{n, plural, other '];
        yield 'a last apostrophe' => ["{n, plural, other {#'", "{n, plural, other {{n, number,0.0}'"];
    }

    public function testTheArgumentsCountedAreNamedOnce(): void
    {
        self::assertSame(['a', '0', 'b'], IcuPluralText::arguments('{a, plural, other {{0, selectordinal, other {}}}} {g, select, other {{b,plural,other{}}}} {a, plural, other {}}'));
        self::assertSame([], IcuPluralText::arguments("{a} '{b, plural, other {}}'"));
    }

    public function testAMessageThatAlsoCountsIsNoRank(): void
    {
        self::assertTrue(IcuPluralText::isOrdinal('{a, selectordinal, other {}}'));
        self::assertFalse(IcuPluralText::isOrdinal('{a, selectordinal, other {}} {b, plural, other {}}'));
        self::assertFalse(IcuPluralText::isOrdinal('{a, plural, other {}} {a, selectordinal, other {}}'));
        self::assertFalse(IcuPluralText::isOrdinal('{a}'));
    }

    public function testTheDecimalsAreThoseAsked(): void
    {
        self::assertSame('{n, plural, other {{n, number,0.00}}}', IcuPluralText::withDecimals('{n, plural, other {#}}', 2));
        self::assertSame('{n, plural, other {{n, number,0.0}}}', IcuPluralText::withDecimals('{n, plural, other {#}}', 0));
    }

    /**
     * Whatever a person typed, a message without plural comes out as it went in, and no message stops the page.
     */
    public function testAnyTextComesOutWhole(): void
    {
        $random = new Randomizer(new Mt19937(20270301));
        $pieces = ['{', '}', "'", '#', 'n', ', ', 'plural', 'select', 'other ', '|', 'é', ' ', 'offset:'];

        for ($run = 0; $run < 2000; ++$run) {
            $message = implode('', array_map(static fn (): string => $pieces[$random->getInt(0, \count($pieces) - 1)], range(1, $random->getInt(1, 30))));
            $written = IcuPluralText::withDecimals($message, 1);

            self::assertSame($message, preg_replace('/\{[^{}]+, number,0\.0\}/', '#', $written));
        }
    }

    #[DataProvider('neighbours')]
    public function testWhatFollowsASignIsReadToo(string $message, string $expected): void
    {
        self::assertSame($expected, IcuPluralText::withDecimals($message, 1));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function neighbours(): iterable
    {
        yield 'an argument' => ['{n, plural, other {{name}#}}', '{n, plural, other {{name}{n, number,0.0}}}'];
        yield 'a quoted text' => ["{n, plural, other {'{'#}}", "{n, plural, other {'{'{n, number,0.0}}}"];
        yield 'a longer one' => ["{n, plural, other {'{ab'#'#'}}", "{n, plural, other {'{ab'{n, number,0.0}'#'}}"];
        yield 'a plural that is quoted' => ["'{{n, plural, other {#}}'", "'{{n, plural, other {#}}'"];
        yield 'an apostrophe and a letter' => ["l'a{n, plural, other {#}}", "l'a{n, plural, other {{n, number,0.0}}}"];
        yield 'two apostrophes' => ["''{n, plural, other {''#}}", "''{n, plural, other {''{n, number,0.0}}}"];
    }
}
