<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use Phil\LocaleBundle\Application\LanguageRange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LanguageRange::class)]
final class LanguageRangeTest extends TestCase
{
    #[DataProvider('tags')]
    public function testATagIsRead(string $tag, string $value, string $key, ?string $script, ?string $region): void
    {
        $range = LanguageRange::tryFromString($tag);

        self::assertInstanceOf(LanguageRange::class, $range);
        self::assertSame([$value, $key, $script, $region], [$range->value, $range->key, $range->script, $range->region]);
        self::assertSame(explode('_', $value)[0], $range->language);
    }

    /**
     * @return iterable<string, array{string, string, string, ?string, ?string}>
     */
    public static function tags(): iterable
    {
        yield 'a language' => ['fr', 'fr', 'fr_Latn', 'Latn', null];
        yield 'a region' => ['fr-CA', 'fr_CA', 'fr_Latn_CA', 'Latn', 'CA'];
        yield 'any case' => ['FR_ca', 'fr_CA', 'fr_Latn_CA', 'Latn', 'CA'];
        yield 'a script' => ['zh-hANT-tw', 'zh_Hant_TW', 'zh_Hant_TW', 'Hant', 'TW'];
        yield 'a likely script' => ['zh-TW', 'zh_TW', 'zh_Hant_TW', 'Hant', 'TW'];
        yield 'a language in its usual script' => ['zh', 'zh', 'zh_Hans', 'Hans', null];
        yield 'an area' => ['es-419', 'es_419', 'es_Latn_419', 'Latn', '419'];
        yield 'a variant' => ['sl-rozaj', 'sl', 'sl_Latn', 'Latn', null];
        yield 'an extension' => ['en-US-u-ca-gregory', 'en_US', 'en_Latn_US', 'Latn', 'US'];
        yield 'a replaced code' => ['iw', 'he', 'he_Hebr', 'Hebr', null];
        yield 'a replaced code with its region' => ['IN-ID', 'id_ID', 'id_Latn_ID', 'Latn', 'ID'];
        yield 'three letters' => ['fil', 'fil', 'fil_Latn', 'Latn', null];
        yield 'a language CLDR does not know' => ['zz', 'zz', 'zz', null, null];
        yield '64 characters' => ['en'.str_repeat('-abcdefg', 7).'-abcde', 'en', 'en_Latn', 'Latn', null];
    }

    #[DataProvider('refused')]
    public function testWhatIsNoTagIsRefused(string $tag): void
    {
        self::assertNull(LanguageRange::tryFromString($tag));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'any language' => ['*'];
        yield 'nothing' => [''];
        yield '65 characters' => ['en'.str_repeat('-abcdefg', 7).'-abcdef'];
        yield 'an end of line' => ["fr\n"];
        yield 'one letter' => ['f'];
        yield 'before' => [' fr'];
        yield 'a null character' => ["fr\0"];
        yield 'a path' => ['fr/../en'];
    }

    /**
     * @param list<string> $parents
     */
    #[DataProvider('parents')]
    public function testTheParentsOfCldr(string $tag, array $parents): void
    {
        self::assertSame($parents, array_map(static fn (LanguageRange $range): string => $range->key, LanguageRange::tryFromString($tag)?->parents() ?? []));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function parents(): iterable
    {
        yield 'a region' => ['fr-BE', ['fr_Latn']];
        yield 'Angola' => ['pt-AO', ['pt_Latn_PT', 'pt_Latn']];
        yield 'Mexico' => ['es-MX', ['es_Latn_419', 'es_Latn']];
        yield 'Taiwan, whose parent is in another script' => ['zh-TW', ['zh_Hant']];
        yield 'mainland China' => ['zh-CN', ['zh_Hans']];
        yield 'Montenegro, whose parent is in Cyrillic' => ['sr-ME', ['sr_Latn']];
        yield 'a language' => ['fr', []];
    }

    #[DataProvider('coverage')]
    public function testARangeWithoutACountryCoversEveryCountry(string $range, string $other, bool $isCovered): void
    {
        $one = LanguageRange::tryFromString($range);
        $two = LanguageRange::tryFromString($other);
        self::assertInstanceOf(LanguageRange::class, $one);
        self::assertInstanceOf(LanguageRange::class, $two);

        self::assertSame($isCovered, $one->covers($two));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function coverage(): iterable
    {
        yield 'its region' => ['fr', 'fr-CA', true];
        yield 'itself' => ['fr', 'fr', true];
        yield 'another region' => ['fr-FR', 'fr-CA', false];
        yield 'an area' => ['es-419', 'es-MX', true];
        yield 'another script' => ['zh', 'zh-TW', false];
        yield 'another language' => ['fr', 'fro', false];
    }
}
