<?php

declare(strict_types=1);

namespace Phil\OpeningHoursBundle\Tests\Unit\Infrastructure;

use IntlDateFormatter;
use Locale;
use Override;
use Phil\OpeningHours\DayOfWeek;
use Phil\OpeningHours\TimeOfDay;
use Phil\OpeningHoursBundle\Infrastructure\Intl\Intl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Component\String\AbstractUnicodeString;

#[CoversClass(Intl::class)]
final class IntlTest extends TestCase
{
    private string $locale;

    #[Override]
    protected function setUp(): void
    {
        $this->locale = Locale::getDefault();
        new ReflectionProperty(Intl::class, 'formatters')->setValue(null, []);
    }

    #[Override]
    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
    }

    public function testEachLanguageAndStyleHasItsOwnFormatter(): void
    {
        self::assertSame(['lundi', 'Monday', 'lundi'], [Intl::day(DayOfWeek::Monday, 'fr_CA'), Intl::day(DayOfWeek::Monday, 'en_US'), Intl::day(DayOfWeek::Monday, 'fr_CA')]);
        self::assertSame(['25 déc. 2026', 'Dec 25, 2026'], [Intl::date('2026-12-25', 'fr_CA'), Intl::date('2026-12-25', 'en_US')]);
        self::assertSame(['09 h 00', '00 h 00'], [Intl::time(TimeOfDay::of(9, 0), 'fr_CA'), Intl::time(TimeOfDay::of(24, 0), 'fr_CA')]);
        self::assertSame('9:00 AM', str_replace("\u{202F}", ' ', Intl::time(TimeOfDay::of(9, 0), 'en_US')));
    }

    public function testWithoutLanguageTheDefaultOneIsReadEachTime(): void
    {
        Locale::setDefault('en_US');
        self::assertSame('Monday', Intl::day(DayOfWeek::Monday, null));

        Locale::setDefault('fr_CA');
        self::assertSame('lundi', Intl::day(DayOfWeek::Monday, null));
    }

    /**
     * Only the first letter becomes a capital, by the rules of the language: the dotted `İ` of Turkish, the `IJ` of
     * Dutch, Portuguese and Catalan words whose following letters stay as they are.
     */
    public function testTheFirstLetterIsACapitalByTheLanguagesRules(): void
    {
        self::assertSame(['İstanbul ili', 'Istanbul ili'], [Intl::capital('istanbul ili', 'tr_TR'), Intl::capital('istanbul ili', 'en')]);
        self::assertSame(['IJsselmeer en ijmuiden', 'IJs', 'Ijs'], [Intl::capital('ijsselmeer en ijmuiden', 'nl'), Intl::capital('ijs', 'nl_BE'), Intl::capital('ijs', 'fr')]);
        self::assertSame(['Segunda-feira – quarta-feira', 'L’hospitalet, d’Urgell'], [Intl::capital('segunda-feira – quarta-feira', 'pt'), Intl::capital('l’hospitalet, d’Urgell', 'ca')]);
        self::assertSame(['« Lundi', 'MARDI', 'ÉTé', ''], [Intl::capital('« lundi', 'fr'), Intl::capital('mARDI', 'fr'), Intl::capital('éTé', 'fr'), Intl::capital('', 'fr')]);
        self::assertSame(['İlkbahar', 'Ilkbahar'], [Intl::capital('ilkbahar', 'tr-Latn-TR'), Intl::capital('ilkbahar', 'trTR')]);

        Locale::setDefault('tr_TR');
        self::assertSame('İlkbahar', Intl::capital('ilkbahar', null));
    }

    /**
     * A primary language that is not two or three letters, whole, keeps the root rules and no transliterator of its own:
     * Symfony String keeps every one it asks for for the life of the worker.
     */
    public function testALanguageOfAnotherShapeLeavesNoTransliteratorBehind(): void
    {
        $cache = new ReflectionProperty(AbstractUnicodeString::class, 'transliterators');
        $texts = array_map(static fn (string $locale): string => Intl::capital('istanbul', $locale), ['i-klingon', 'no-bok', 'tr1', '1tr']);
        $kept = array_keys((array) $cache->getValue());

        self::assertSame(['Istanbul', 'Istanbul', 'Istanbul', 'Istanbul'], $texts);
        self::assertSame([], array_values(array_intersect(['i-klingon-Title', 'no-bok-Title', 'tr1-Title', '1tr-Title'], $kept)));
    }

    public function testManyLanguagesStillWriteTheirOwnWords(): void
    {
        foreach (range(1, 100) as $number) {
            Intl::day(DayOfWeek::Monday, 'en_'.$number);
        }

        self::assertSame(['Montag', 'lunes', 'lundi'], [Intl::day(DayOfWeek::Monday, 'de'), Intl::day(DayOfWeek::Monday, 'es'), Intl::day(DayOfWeek::Monday, 'fr_CA')]);
    }

    public function testAFormatterIsBuiltOnceAndKeptForItsLanguageAndStyle(): void
    {
        Intl::day(DayOfWeek::Monday, 'fr_CA');
        $day = $this->kept()['fr_CA'][IntlDateFormatter::NONE][IntlDateFormatter::NONE];
        Intl::day(DayOfWeek::Tuesday, 'fr_CA');
        Intl::date('2026-12-25', 'fr_CA');
        Intl::time(TimeOfDay::of(9, 0), 'fr_CA');

        $kept = $this->kept();
        self::assertSame($day, $kept['fr_CA'][IntlDateFormatter::NONE][IntlDateFormatter::NONE]);
        self::assertSame([IntlDateFormatter::NONE, IntlDateFormatter::MEDIUM], array_keys($kept['fr_CA']));
        self::assertSame([IntlDateFormatter::NONE, IntlDateFormatter::SHORT], array_keys($kept['fr_CA'][IntlDateFormatter::NONE]));
        self::assertSame('EEEE', $day->getPattern());
    }

    public function testTheFormattersOfSixtyFourLanguagesAreKeptThenBuiltAgain(): void
    {
        $locales = array_map(static fn (int $number): string => 'en_'.$number, range(1, 64));

        foreach ($locales as $locale) {
            Intl::day(DayOfWeek::Monday, $locale);
        }

        self::assertSame($locales, array_keys($this->kept()));

        Intl::date('2026-12-25', 'en_1');
        self::assertCount(64, $this->kept());

        Intl::day(DayOfWeek::Monday, 'en_65');
        self::assertSame(['en_65'], array_keys($this->kept()));
    }

    /**
     * @return array<string, array<int, array<int, IntlDateFormatter>>>
     */
    private function kept(): array
    {
        /** @var array<string, array<int, array<int, IntlDateFormatter>>> */
        return new ReflectionProperty(Intl::class, 'formatters')->getValue();
    }
}
