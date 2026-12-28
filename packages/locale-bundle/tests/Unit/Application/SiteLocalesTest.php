<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use InvalidArgumentException;
use Phil\LocaleBundle\Application\LocaleFormats;
use Phil\LocaleBundle\Application\ServedLocale;
use Phil\LocaleBundle\Application\SiteLocales;
use Phil\LocaleDimensions\Exception\InvalidLocaleDimension;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-import-type LocaleConfig from SiteLocales
 */
#[CoversClass(LocaleFormats::class)]
#[CoversClass(ServedLocale::class)]
#[CoversClass(SiteLocales::class)]
final class SiteLocalesTest extends TestCase
{
    /**
     * @param array<string, LocaleConfig> $locales
     * @param list<string>                $asked
     */
    #[DataProvider('requests')]
    public function testTheClosestLocale(array $locales, array $asked, ?string $expected): void
    {
        self::assertSame($expected, new SiteLocales($locales)->closest($asked)?->locale->value);
    }

    /**
     * @return iterable<string, array{array<string, LocaleConfig>, list<string>, ?string}>
     */
    public static function requests(): iterable
    {
        $chinese = ['zh' => [], 'en' => []];
        $portuguese = ['en' => [], 'pt_PT' => []];

        // The table of doc/usage.md.
        yield 'fr-BE' => [['fr' => [], 'en' => []], ['fr-BE'], 'fr'];
        yield 'pt-AO' => [$portuguese, ['pt-AO'], 'pt_PT'];
        yield 'pt-BR' => [$portuguese, ['pt-BR'], null];
        yield 'pt-BR, accepted' => [['en' => [], 'pt_PT' => ['accepts' => ['pt']]], ['pt-BR'], 'pt_PT'];
        yield 'fr' => [['en' => [], 'fr_CA' => []], ['fr'], 'fr_CA'];
        yield 'fr-FR' => [['fr_CA' => [], 'en' => []], ['fr-FR'], null];
        yield 'fr-FR, accepted' => [['en' => [], 'fr_CA' => ['accepts' => ['fr']]], ['fr-FR'], 'fr_CA'];
        yield 'zh-TW' => [$chinese, ['zh-TW'], null];

        yield 'zh-CN' => [$chinese, ['zh-CN'], 'zh'];
        yield 'zh-Hant' => [['zh' => [], 'zh_TW' => []], ['zh-Hant'], 'zh_TW'];
        yield 'es-MX' => [['en' => [], 'es' => []], ['es-MX'], 'es'];
        yield 'es-419' => [['en' => [], 'es_MX' => []], ['es-419'], 'es_MX'];
        yield 'es-419, accepted' => [['es' => [], 'es_MX' => ['accepts' => ['es-419']]], ['es-419'], 'es_MX'];
        yield 'sr-ME, in another script' => [['sr' => [], 'en' => []], ['sr-ME'], null];
        yield 'the preferred one first' => [['pt_PT' => [], 'en' => []], ['pt-BR', 'en'], 'en'];
        yield 'what is no tag is skipped' => [['fr' => [], 'en' => []], ['*', 'en'], 'en'];
        yield 'a served one before the broader one' => [['fr' => [], 'fr_CA' => []], ['fr-CA'], 'fr_CA'];
        yield 'the first of its language' => [['en' => [], 'fr_CA' => [], 'fr_FR' => []], ['fr'], 'fr_CA'];
        yield 'nothing asked' => [['fr' => []], [], null];
    }

    public function testTheLocalesOfTheSite(): void
    {
        $locales = new SiteLocales([
            'fr' => ['host' => 'fr.example', 'formats' => ['fr_CA', 'fr_FR'], 'fallbacks' => ['en']],
            'en' => ['host' => 'en.example', 'name' => 'Plain English'],
            'fr_BE' => ['host' => 'be.example'],
        ], 'en');

        self::assertSame(['fr', 'en', 'fr_BE'], array_map(static fn (ServedLocale $served): string => $served->locale->value, $locales->all()));
        self::assertSame(['Français', 'Plain English', 'Français (Belgique)'], array_column($locales->all(), 'name'));
        self::assertSame('en', $locales->default->locale->value);
        self::assertSame(['fr_CA', 'fr_FR'], array_map(static fn (Locale $format): string => $format->value, $locales->all()[0]->formats));
        self::assertSame(['en'], array_map(static fn (Locale $format): string => $format->value, $locales->all()[1]->formats));
        self::assertSame($locales->all()[0], $locales->find('fr'));
        self::assertNull($locales->find('fr_FR'));
        self::assertSame($locales->all()[1], $locales->onHost('EN.example'));
        self::assertNull($locales->onHost('example'));
        self::assertSame(['fr', 'en'], array_map(static fn (Locale $locale): string => $locale->value, $locales->declared->chainFor(Locale::fromString('fr'))->locales));
        self::assertSame('fr', new SiteLocales(['fr' => [], 'en' => []])->default->locale->value);
    }

    /**
     * @param array<string, LocaleConfig> $locales
     */
    #[DataProvider('refused')]
    public function testAMistakeIsRefusedInWords(array $locales, ?string $default, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs($message);

        new SiteLocales($locales, $default);
    }

    /**
     * @return iterable<string, array{array<string, LocaleConfig>, ?string, string}>
     */
    public static function refused(): iterable
    {
        yield 'a host for two' => [['fr' => ['host' => 'example.com'], 'en' => ['host' => 'example.com']], null, 'The host "example.com" serves both "fr" and "en": each locale has its own.'];
        yield 'a host for one of two' => [['en' => [], 'fr' => ['host' => 'fr.example']], null, 'Either every locale has a host of its own, or none has.'];
        yield 'an unknown default' => [['fr' => []], 'en', 'The default locale "en" is not one the site serves.'];
        yield 'two for one tag' => [['fr' => ['accepts' => ['it', 'de']], 'en' => ['accepts' => ['de-Latn']]], null, '"en" accepts "de-Latn", which "fr" already answers.'];
        yield 'a tag served by another' => [['fr' => ['accepts' => ['en']], 'en' => []], null, '"fr" accepts "en", which "en" already answers.'];
        yield 'what is no tag' => [['fr' => ['accepts' => ['*']]], null, '"*" is not a language tag such as "fr" or "pt-BR".'];
        yield 'a format of another language' => [['fr' => ['formats' => ['fr_CA', 'en_CA']]], null, 'The format "en_CA" of "fr" would write its months in another language.'];

        foreach (['Example.com', 'https://example.com', 'example.com:80', 'example.com/fr', "example.com\n", '-a.example', '', str_repeat('a', 64).'.example', str_repeat('abc.', 63).'ab'] as $host) {
            yield 'the host '.$host => [['fr' => ['host' => $host]], null, \sprintf('The host of "fr" is a lowercase name without scheme, port nor path, such as "example.com"; "%s" is not.', $host)];
        }
    }

    public function testTheLongestHostAndATagAcceptedTwice(): void
    {
        $locales = new SiteLocales(['fr' => ['host' => str_repeat('abc.', 63).'a', 'accepts' => ['pt', 'pt-Latn']], 'en' => ['host' => str_repeat('a', 63).'.example']]);

        self::assertSame('fr', $locales->closest(['pt-BR'])?->locale->value);
    }

    public function testTheDeclarationsOfTheLocalesAreThoseOfLocaleDimensions(): void
    {
        foreach ([[], ['fr-CA' => []], ['fr' => ['fallbacks' => ['en']]], ['fr' => ['formats' => ['fr-CA']]]] as $locales) {
            try {
                new SiteLocales($locales);
                self::fail('Accepted: '.json_encode($locales));
            } catch (InvalidArgumentException|InvalidLocaleDimension $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    /**
     * @param list<string> $asked
     */
    #[DataProvider('formats')]
    public function testTheFormatsAreThoseOfTheRegionOfTheVisitor(array $asked, string $expected): void
    {
        $served = new SiteLocales(['fr' => ['formats' => ['fr_FR', 'fr_CA', 'fr']]])->default;

        self::assertSame($expected, LocaleFormats::choose($served, $asked)->value);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function formats(): iterable
    {
        yield 'another language of the region' => [['en-CA'], 'fr_CA'];
        yield 'a region without a format' => [['fr-BE'], 'fr_FR'];
        yield 'no region' => [['fr'], 'fr_FR'];
        yield 'the first region that has one' => [['en', 'de-DE', '*', 'en-CA', 'fr-FR'], 'fr_CA'];
        yield 'nothing' => [[], 'fr_FR'];
    }
}
