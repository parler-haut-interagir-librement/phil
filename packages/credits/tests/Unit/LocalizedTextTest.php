<?php

declare(strict_types=1);

namespace Phil\Credits\Tests\Unit;

use Phil\Credits\Internal\LanguageTag;
use Phil\Credits\LocalizedText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalizedText::class)]
#[CoversClass(LanguageTag::class)]
final class LocalizedTextTest extends TestCase
{
    use AssertsInvalidCredits;

    #[DataProvider('tags')]
    public function testATagIsNormalized(string $tag, ?string $normalized): void
    {
        self::assertSame($normalized, LanguageTag::normalize($tag));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function tags(): iterable
    {
        yield 'a locale' => ['fr_CA', 'fr-CA'];
        yield 'the wrong case' => ['FR-ca', 'fr-CA'];
        yield 'a script and a region' => ['zh-hant-tw', 'zh-Hant-TW'];
        yield 'three letters and a numeric region' => ['SPA-419', 'spa-419'];
        yield 'a variant' => ['ca-ES-Valencia', 'ca-ES-valencia'];
        yield 'three subtags' => ['de-Latn-DE-1996', 'de-Latn-DE-1996'];
        yield 'four subtags' => ['de-Latn-DE-1996-1997', null];
        yield 'one letter' => ['f', null];
        yield 'four letters' => ['fran', null];
        yield 'a long subtag' => ['fr-abcdefghi', null];
        yield 'a short subtag' => ['fr-a', null];
        yield 'empty' => ['', null];
        yield 'a new line' => ["fr\n", null];
        yield 'a new line after a region' => ["fr-CA\n", null];
        yield 'something before' => ['?fr', null];
    }

    public function testTheTextsAreKeptByNormalizedTag(): void
    {
        self::assertSame(['en' => 'Hello', 'fr-CA' => 'Allô'], LocalizedText::of(['fr_CA' => ' Allô ', 'en' => 'Hello'])->texts);
    }

    public function testTheRulesOfTheTexts(): void
    {
        self::assertInvalid('a text is not under a language tag such as "en" or "fr-CA"', static fn (): LocalizedText => LocalizedText::of(['x']));
        self::assertInvalid('there are two texts in "fr-CA"', static fn (): LocalizedText => LocalizedText::of(['fr_CA' => 'a', 'fr-CA' => 'b']));
        self::assertInvalid('the text in "fr" is empty', static fn (): LocalizedText => LocalizedText::of(['fr' => ' ']));
        self::assertInvalid('the text in "fr" is longer than 500 characters', static fn (): LocalizedText => LocalizedText::of(['fr' => str_repeat('a', 501)]));
        self::assertSame(500, \strlen(LocalizedText::of(['fr' => str_repeat('a', 500)])->in('fr')));
    }

    public function testThereAreOneToFiftyLanguages(): void
    {
        $texts = [];

        for ($index = 0; $index < 50; ++$index) {
            $texts['a'.\chr(97 + intdiv($index, 26)).\chr(97 + $index % 26)] = 'x';
        }

        self::assertCount(50, LocalizedText::of($texts)->texts);
        self::assertInvalid('a text is not in 1 to 50 languages', static fn (): LocalizedText => LocalizedText::of([...$texts, 'fr' => 'x']));
        self::assertInvalid('a text is not in 1 to 50 languages', static fn (): LocalizedText => LocalizedText::of([]));
    }

    /**
     * @param array<string, string> $texts
     */
    #[DataProvider('answers')]
    public function testTheLanguageOfTheAnswer(array $texts, string $asked, string $answered): void
    {
        $text = LocalizedText::of($texts);

        self::assertSame($answered, $text->languageFor($asked));
        self::assertSame($texts[$answered], $text->in($asked));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function answers(): iterable
    {
        $all = ['en' => 'e', 'fr' => 'f', 'fr-CA' => 'c', 'zh-Hant' => 'h'];

        yield 'the language asked' => [$all, 'fr_CA', 'fr-CA'];
        yield 'a shorter form' => [$all, 'fr-FR', 'fr'];
        yield 'a shorter form with a script' => [$all, 'zh-Hant-TW', 'zh-Hant'];
        yield 'another region' => [['en' => 'e', 'pt-BR' => 'b'], 'pt-PT', 'pt-BR'];
        yield 'another region when a longer code starts the same' => [['en' => 'e', 'fry' => 'y'], 'fr', 'en'];
        yield 'not a shorter code that starts the same' => [['en' => 'e', 'fr' => 'f'], 'fry', 'en'];
        yield 'English' => [['de' => 'd', 'en' => 'e'], 'fr', 'en'];
        yield 'the first' => [['de' => 'd', 'it' => 'i'], 'fr', 'de'];
        yield 'English when the language is not a tag' => [['de' => 'd', 'en-GB' => 'g'], '???', 'en-GB'];
    }

    /**
     * PostgreSQL and MySQL order the keys of a JSON object again.
     */
    public function testTheOrderTheTextsAreGivenInChangesNothing(): void
    {
        $one = LocalizedText::of(['it' => 'i', 'pt-PT' => 'p', 'pt-BR' => 'b', 'de' => 'd']);
        $other = LocalizedText::of(['de' => 'd', 'pt-BR' => 'b', 'pt-PT' => 'p', 'it' => 'i']);

        self::assertSame($one->texts, $other->texts);
        self::assertSame(['d', 'b'], [$one->in('ja'), $one->in('pt')]);
        self::assertTrue($one->equals($other));
    }

    public function testEquality(): void
    {
        $text = LocalizedText::of(['en' => 'a', 'fr' => 'b']);

        self::assertFalse($text->equals(LocalizedText::of(['en' => 'a'])));
        self::assertFalse(LocalizedText::of(['en' => 'a'])->equals($text));
        self::assertFalse($text->equals(LocalizedText::of(['en' => 'a', 'fr' => 'c'])));
        self::assertFalse($text->equals(LocalizedText::of(['en' => 'a', 'de' => 'b'])));
    }
}
