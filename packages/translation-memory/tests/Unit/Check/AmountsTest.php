<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Tests\Unit\Check;

use Phil\TranslationMemory\Check\Amounts;
use Phil\TranslationMemory\Check\Checked;
use Phil\TranslationMemory\Check\CheckIssue;
use Phil\TranslationMemory\LanguageTag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Amounts::class)]
final class AmountsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function faithful(): iterable
    {
        yield 'the separator of the language' => ['Pay 12.50 CAD now.', 'Payez 12,50 CAD maintenant.'];
        yield 'the sign on the other side' => ['Pay $12.50.', 'Payez 12,50 $.'];
        yield 'a no-break space' => ['Pay $12.50.', "Payez 12,50\u{00A0}$."];
        yield 'thousands by a comma, then a space' => ['Pay $1,250.', 'Payez 1 250 $.'];
        yield 'thousands and decimals' => ['Pay $1,250.50.', 'Payez 1 250,50 $.'];
        yield 'thousands by an apostrophe' => ['Pay CHF 1,250.', 'Payez 1’250 CHF.'];
        yield 'millions' => ['Raised $1,250,000.', 'Récolté : 1 250 000 $.'];
        yield 'useless zeros' => ['Pay $12.00.', 'Payez 12 $.'];
        yield 'less than one' => ['Pay $.', 'Payez $.'];
        yield 'cents' => ['Pay €0.50.', 'Payez 0,50 €.'];
        yield 'a sign and its code' => ['Pay $12 CAD.', 'Payez 12 $ CA.'];
        yield 'the country added' => ['Pay $12.', 'Payez 12 $ CA.'];
        yield 'the country dropped' => ['Pay US$12.', 'Payez 12 $.'];
        yield 'the country before the sign' => ['Pay CA$12.', 'Payez 12 CAD.'];
        yield 'the sign stuck to the country' => ['Pay 12 USD.', 'Payez 12 $US.'];
        yield 'currencies in words' => ['Pay 12 dollars or 9 euros.', 'Payez 12 $ ou 9 €.'];
        yield 'pounds and yens' => ['£5 or ¥700', '5 £ ou 700 ¥'];
        yield 'a percentage' => ['Save 15%!', 'Économisez 15 % !'];
        yield 'a percentage in words' => ['Save 15 percent.', 'Économisez 15 pour cent.'];
        yield 'words in capitals' => ['Save 15 PERCENT, 12 DOLLARS or 9 EUROS.', 'Économisez 15 %, 12 $ ou 9 €.'];
        yield 'a zero before' => ['Save 05%.', 'Économisez 5 %.'];
        yield 'decimals by the comma of another language' => ['Save 12,5%.', 'Économisez 12,5 %.'];
        yield 'another order' => ['15% off $20', '20 $, moins 15 %'];
        yield 'said twice' => ['Save 15%.', 'Économisez 15 %, oui, 15 %.'];
        yield 'a tag inside' => ['Pay <b>12.50</b> CAD.', 'Payez <b>12,50</b> CAD.'];
        yield 'numbers alone' => ['2 to 4 players', 'De 3 à 5 joueurs'];
        yield 'a code that is no currency' => ['Room 12 ABC', 'Salle 13 ABC'];
        yield 'a number inside a word' => ['Seat B12 CAD', 'Place B13 CAD'];
        yield 'a placeholder' => ['Page 3 %total%', 'Page 4 %total%'];
        yield 'three decimals in French' => ['1.255 EUR', '1,255 EUR'];
    }

    #[DataProvider('faithful')]
    public function testAnAmountWrittenTheWayOfTheLanguagePasses(string $source, string $target): void
    {
        self::assertSame([], $this->issues($source, $target));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function changed(): iterable
    {
        yield 'ten times more' => ['Pay 12.50 CAD.', 'Payez 125,00 CAD.', 'The amounts differ: the source has “12.50 CAD”, the target “125,00 CAD”.'];
        yield 'another currency' => ['Pay 12.50 CAD.', 'Payez 12,50 USD.', 'The amounts differ: the source has “12.50 CAD”, the target “12,50 USD”.'];
        yield 'another sign' => ['Pay $12.', 'Payez 12 €.', 'The amounts differ: the source has “$12”, the target “12 €”.'];
        yield 'two countries' => ['Pay CA$12.', 'Payez 12 $ US.', 'The amounts differ: the source has “CA$12”, the target “12 $ US”.'];
        yield 'another discount' => ['Save 15%.', 'Économisez 50 %.', 'The amounts differ: the source has “15%”, the target “50 %”.'];
        yield 'a discount for a price' => ['Save 15%.', 'Économisez 15 $.', 'The amounts differ: the source has “15%”, the target “15 $”.'];
        yield 'lost' => ['Pay $12.', 'Payez.', 'The amounts differ: the source has “$12”, the target none of its own.'];
        yield 'added' => ['Pay.', 'Payez 12 $.', 'The amounts differ: the source has none of its own, the target “12 $”.'];
        yield 'only those that differ, once each' => ['$5, $12, $12', '5 $, 13 $, 14 $', 'The amounts differ: the source has “$12”, the target “13 $”, “14 $”.'];
        yield 'thousands read as decimals' => ['Pay $1,250.', 'Payez 1,250 $.', 'The amounts differ: the source has “$1,250”, the target “1,250 $”.'];
        yield 'cents dropped' => ['Pay $1,250.55.', 'Payez 1 250 $.', 'The amounts differ: the source has “$1,250.55”, the target “1 250 $”.'];
        yield 'another discount in words' => ['Save 15 percent.', 'Économisez 50 pour cent.', 'The amounts differ: the source has “15 percent”, the target “50 pour cent”.'];
        yield 'the code after the sign' => ['Pay $12 CAD.', 'Payez 12 USD.', 'The amounts differ: the source has “$12 CAD”, the target “12 USD”.'];
        yield 'other cents' => ['Pay $12.50.', 'Payez 12,60 $.', 'The amounts differ: the source has “$12.50”, the target “12,60 $”.'];
        yield 'the separator moved' => ['Save 12.5%.', 'Économisez 1,25 %.', 'The amounts differ: the source has “12.5%”, the target “1,25 %”.'];
        yield 'a currency with no sign' => ['Pay CHF 12.', 'Payez 12 $.', 'The amounts differ: the source has “CHF 12”, the target “12 $”.'];
    }

    #[DataProvider('changed')]
    public function testAnAmountThatChangedIsReported(string $source, string $target, string $issue): void
    {
        self::assertSame([[Amounts::NAME, $issue]], $this->issues($source, $target));
    }

    public function testTheLanguageOfEachTextReadsItsSeparators(): void
    {
        self::assertSame([], $this->issues('1,250 $', '$1.250', 'fr', 'en'));
        self::assertSame([], $this->issues('$1,250', '1.250 $', 'en', 'de'));
        self::assertSame([], $this->issues('$1,250,000', '1.250.000 $', 'en', 'de'));
        self::assertSame([], $this->issues('$1,250.555', '1.250,555 $', 'en', 'de'));
    }

    /**
     * @return list<array{string, string}>
     */
    private function issues(string $source, string $target, string $from = 'en', string $to = 'fr-CA'): array
    {
        return array_map(static fn (CheckIssue $issue): array => [$issue->check, $issue->message], new Amounts()->check(new Checked($source, $target, LanguageTag::of($from), LanguageTag::of($to))));
    }
}
