<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Application;

use Phil\TimelineBundle\Application\DateWriter;
use Phil\TimelineBundle\Application\Texts;
use Phil\TimelineBundle\Domain\FuzzyDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Contracts\Translation\TranslatorInterface;

#[CoversClass(DateWriter::class)]
#[CoversClass(Texts::class)]
final class DateWriterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function dates(): iterable
    {
        yield 'a year' => ['1820', '1820', '1820'];
        yield 'a month' => ['1820-05', 'May 1820', 'mai 1820'];
        yield 'a day' => ['1820-05-14', 'May 14, 1820', '14 mai 1820'];
        yield 'a minute' => ['1820-05-14T09:30', 'May 14, 1820 at 9:30 AM', '14 mai 1820 à 09:30'];
        yield 'a decade' => ['182X', '1820s', 'années 1820'];
        yield 'a century' => ['18XX', '19th century', '19e siècle'];
        yield 'the first century' => ['00XX', '1st century', '1er siècle'];
        yield 'the last century' => ['99XX', '100th century', '100e siècle'];
        yield 'a spring' => ['2001-21', 'spring 2001', 'printemps 2001'];
        yield 'a summer' => ['2001-22', 'summer 2001', 'été 2001'];
        yield 'an autumn' => ['2001-23', 'autumn 2001', 'automne 2001'];
        yield 'a winter' => ['2001-24', 'winter 2001', 'hiver 2001'];
        yield 'a southern winter' => ['2001-32', 'winter 2001', 'hiver 2001'];
        yield 'about a spring' => ['2001-21~', 'c. spring 2001', 'vers le printemps 2001'];
        yield 'on or before a summer' => ['..2001-22', 'before summer 2001', 'avant l’été 2001'];
        yield 'on or after an autumn' => ['2001-23..', 'after autumn 2001', 'après l’automne 2001'];
        yield 'on or after a winter' => ['2001-24..', 'after winter 2001', 'après l’hiver 2001'];
        yield 'a season before the common era' => ['-0043-21', 'spring 44 BCE', 'printemps 44 av. J.-C.'];
        yield 'about' => ['1820~', 'c. 1820', 'vers 1820'];
        yield 'on or before' => ['..1820-05', 'before May 1820', 'avant mai 1820'];
        yield 'on or after' => ['182X..', 'after 1820s', 'après années 1820'];
        yield 'before the common era' => ['-0043-03-15', 'March 15, 44 BCE', '15 mars 44 av. J.-C.'];
        yield 'a leap day before the era' => ['-0044-02-29', 'February 29, 45 BCE', '29 février 45 av. J.-C.'];
        yield 'year 0' => ['0000', '1 BCE', '1 av. J.-C.'];
        yield 'year 1' => ['0001', '1', '1'];
        yield 'the last minute' => ['9999-12-31T23:59', 'December 31, 9999 at 11:59 PM', '31 décembre 9999 à 23:59'];
        yield 'the first minute' => ['-9999-01-01T00:00', 'January 1, 10000 at 12:00 AM BCE', '1 janvier 10000 à 00:00 av. J.-C.'];
        yield 'before the Gregorian reform' => ['1066-10-14', 'October 14, 1066', '14 octobre 1066'];
    }

    #[DataProvider('dates')]
    public function testADateIsWrittenAsAReaderSaysIt(string $text, string $english, string $french): void
    {
        $writer = new DateWriter();
        $date = FuzzyDate::parse($text);

        self::assertSame($english, $this->plain($writer->write($date)));
        self::assertSame($french, $this->plain($writer->write($date, 'fr')));
        self::assertSame($french, $this->plain(new DateWriter($this->texts('fr'))->write($date)));
        self::assertSame($english, $this->plain(new DateWriter($this->texts('fr'))->write($date, 'en')));
    }

    public function testASpanHasAStartAndAnEndOrNoEndYet(): void
    {
        $writer = new DateWriter();

        self::assertSame('1994 to 1999', $writer->span(FuzzyDate::parse('1994'), FuzzyDate::parse('1999')));
        self::assertSame('since 2020', $writer->span(FuzzyDate::parse('2020'), null));
        self::assertSame('1994 au 1999', $writer->span(FuzzyDate::parse('1994'), FuzzyDate::parse('1999'), 'fr'));
        self::assertSame('depuis mai 2020', $this->plain(new DateWriter($this->texts('fr'))->span(FuzzyDate::parse('2020-05'), null)));
    }

    public function testASpanOfSeasons(): void
    {
        $writer = new DateWriter();
        $spring = FuzzyDate::parse('2001-21');
        $summer = FuzzyDate::parse('2002-22');

        self::assertSame('spring 2001 to summer 2002', $writer->span($spring, $summer));
        self::assertSame('printemps 2001 – été 2002', $writer->span($spring, $summer, 'fr'));
        self::assertSame('printemps 2001 au 2003', $writer->span($spring, FuzzyDate::parse('2003'), 'fr'));
        self::assertSame('since spring 2001', $writer->span($spring, null));
        self::assertSame('depuis le printemps 2001', $writer->span($spring, null, 'fr'));
    }

    public function testWithoutATranslatorTheLanguageOfTheLocalePicksTheCatalog(): void
    {
        $texts = new Texts();

        self::assertSame('vers 1820', $texts->text('date.circa', ['%date%' => '1820'], 'FR_ca'));
        self::assertSame('c. 1820', $texts->text('date.circa', ['%date%' => '1820'], 'de'));
        self::assertSame('c. 1820', $texts->text('date.circa', ['%date%' => '1820']));
        self::assertSame('Only the first 3 entries are shown.', $texts->text('timeline.truncated', ['%count%' => 3]));
        self::assertSame('missing.key', $texts->text('missing.key'));
        self::assertSame('en', $texts->locale());
        self::assertSame('fr', $texts->locale('fr'));
    }

    public function testATranslatorGivesTheTextsAndTheLocale(): void
    {
        $texts = $this->texts('fr');

        self::assertSame('fr', $texts->locale());
        self::assertSame('de', $texts->locale('de'));
        self::assertSame('Sans lieu', $texts->text('chronicle.unplaced'));
        self::assertSame('Without a place', $texts->text('chronicle.unplaced', [], 'en'));
    }

    public function testATranslatorWithoutALocaleLeavesEnglish(): void
    {
        $translator = new class implements TranslatorInterface {
            /**
             * @param array<array-key, mixed> $parameters
             */
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return $domain.':'.$id.':'.($locale ?? '-');
            }

            public function getLocale(): string
            {
                return 'fr';
            }
        };

        self::assertSame('en', new Texts($translator)->locale());
        self::assertSame('phil_timeline:chronicle.unplaced:-', new Texts($translator)->text('chronicle.unplaced'));
    }

    public function testBothCatalogsHaveTheSameKeys(): void
    {
        $english = require \dirname(__DIR__, 3).'/translations/phil_timeline.en.php';
        $french = require \dirname(__DIR__, 3).'/translations/phil_timeline.fr.php';

        self::assertIsArray($english);
        self::assertIsArray($french);
        self::assertSame(array_keys($english), array_keys($french));
    }

    private function texts(string $locale): Texts
    {
        $translator = new Translator($locale);
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $language) {
            $translator->addResource('php', \dirname(__DIR__, 3).'/translations/phil_timeline.'.$language.'.php', $language, Texts::DOMAIN);
        }

        return new Texts($translator);
    }

    /**
     * ICU writes narrow and non-breaking spaces between some parts: the tests read them as spaces.
     */
    private function plain(string $written): string
    {
        return str_replace(["\u{202F}", "\u{00A0}"], ' ', $written);
    }
}
