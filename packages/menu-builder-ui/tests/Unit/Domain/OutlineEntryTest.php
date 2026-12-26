<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Domain;

use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Domain\ValueObject\PlainText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OutlineEntry::class)]
#[CoversClass(PlainText::class)]
final class OutlineEntryTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, string|null, list<string>, string}>
     */
    public static function labels(): iterable
    {
        yield 'its own' => [['en' => 'Home', 'fr' => 'Accueil'], 'fr', ['en'], 'Accueil'];
        yield 'the language of a region' => [['en' => 'Home', 'fr' => 'Accueil'], 'fr_CA', ['en'], 'Accueil'];
        yield 'the same region, written otherwise' => [['fr' => 'Accueil', 'fr_CA' => 'Bienvenue'], 'fr-ca', [], 'Bienvenue'];
        yield 'another region' => [['en' => 'Home', 'fr_FR' => 'Accueil'], 'fr_CA', ['en'], 'Accueil'];
        yield 'a region of the language alone' => [['en' => 'Home', 'fr_CA' => 'Accueil'], 'fr', ['en'], 'Accueil'];
        yield 'a script and a region' => [['en' => 'Home', 'zh_Hant' => '首頁'], 'zh_Hant_TW', ['en'], '首頁'];
        yield 'the first fallback that has one' => [['de' => 'Start', 'en' => 'Home'], 'fr', ['es', 'en', 'de'], 'Home'];
        yield 'a fallback without a language asked' => [['de' => 'Start', 'en' => 'Home'], null, ['en'], 'Home'];
        yield 'any' => [['de' => 'Start', 'en' => 'Home'], 'fr', ['es'], 'Start'];
        yield 'none' => [[], 'fr', ['en'], ''];
    }

    /**
     * @param array<string, string> $labels
     * @param list<string>          $fallbacks
     */
    #[DataProvider('labels')]
    public function testTheLabelIsTheClosestOne(array $labels, ?string $locale, array $fallbacks, string $expected): void
    {
        self::assertSame($expected, OutlineEntry::of('a', $labels)->label($locale, $fallbacks));
    }

    public function testALabelIsOnOneLineWithoutWhatShowsNothing(): void
    {
        $labels = OutlineEntry::of('a', [
            'en' => "  Our\n\u{00A0}games\t",
            'fr' => "a\u{202E}b\u{0007}c\u{200B}",
            'de' => "👩\u{200D}🚀",
            'es' => "\u{00A0}\u{FEFF} ",
            'it' => "a\xFFb",
        ])->labels;

        self::assertSame(['en' => 'Our games', 'fr' => 'abc', 'de' => "👩\u{200D}🚀", 'it' => 'a?b'], $labels);
    }

    public function testALabelHasUpToTwoHundredCharacters(): void
    {
        self::assertSame(str_repeat('é', 200), OutlineEntry::of('a', ['fr' => str_repeat('é', 200).' '])->labels['fr']);

        $this->expectExceptionObject(InvalidOutline::because('A label of the entry "a" is longer than 200 characters.'));
        OutlineEntry::of('a', ['fr' => str_repeat('é', 201)]);
    }

    public function testAnEntryHasLabelsInUpToFortyLanguages(): void
    {
        $labels = [];

        for ($number = 0; $number < 40; ++$number) {
            $labels['en_'.$number] = 'A';
        }

        self::assertCount(40, OutlineEntry::of('a', [...$labels, 'de' => ''])->labels);

        $this->expectExceptionObject(InvalidOutline::because('The entry "a" has labels in more than 40 languages.'));
        OutlineEntry::of('a', [...$labels, 'de' => 'A']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function languages(): iterable
    {
        yield 'a language' => ['fr', true];
        yield 'eight letters' => ['abcdefgh', true];
        yield 'five parts' => ['zh_Hant-TW_x_y', true];
        yield 'a letter' => ['f', false];
        yield 'nine letters' => ['abcdefghi', false];
        yield 'six parts' => ['zh_a_b_c_d_e', false];
        yield 'nine letters after' => ['fr_abcdefghi', false];
        yield 'nothing after' => ['fr_', false];
        yield 'a line end' => ["fr\n", false];
        yield 'before' => [' fr', false];
    }

    #[DataProvider('languages')]
    public function testALabelIsInALanguage(string $locale, bool $isLanguage): void
    {
        if (!$isLanguage) {
            $this->expectExceptionObject(InvalidOutline::because('A label of the entry "a" is in no language.'));
        }

        self::assertSame([$locale => 'A'], OutlineEntry::of('a', [$locale => 'A'])->labels);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function keys(): iterable
    {
        yield 'a number' => ['12', true];
        yield 'every sign' => ['a_b-c.d', true];
        yield 'a hundred' => [str_repeat('a', 100), true];
        yield 'one more' => [str_repeat('a', 101), false];
        yield 'none' => ['', false];
        yield 'a sign first' => ['-a', false];
        yield 'a line end' => ["a\n", false];
        yield 'before' => [' a', false];
    }

    #[DataProvider('keys')]
    public function testAKeyIsOneOfTheMenus(string $key, bool $isKey): void
    {
        self::assertSame($isKey, OutlineEntry::isKey($key));

        if (!$isKey) {
            $this->expectExceptionObject(InvalidOutline::because('The key of an entry is up to 100 letters, digits, "_", "-" and ".".'));
        }

        self::assertSame($key, OutlineEntry::of($key)->key);
    }

    public function testADepthIsOneOfFive(): void
    {
        self::assertSame(0, OutlineEntry::of('a')->depth);
        self::assertSame(4, OutlineEntry::of('a')->atDepth(4)->depth);

        foreach ([-1, 5] as $depth) {
            try {
                OutlineEntry::of('a', depth: $depth);
                self::fail('It is refused.');
            } catch (InvalidOutline $refused) {
                self::assertSame(\sprintf('The entry "a" is at depth %d: a menu has up to 5 levels.', $depth), $refused->getMessage());
                self::assertSame(['error.invalid', []], [$refused->translationKey(), $refused->translationParameters()]);
            }
        }
    }

    public function testADestinationIsAnIdentifier(): void
    {
        $this->expectExceptionObject(InvalidOutline::because('The destination of the entry "a" is not an identifier.'));
        OutlineEntry::of('a', destination: 'javascript:alert(1)');
    }

    public function testANewKeyIsNoOther(): void
    {
        $keys = array_map(OutlineEntry::newKey(...), range(1, 200));

        self::assertCount(200, array_unique($keys));
        self::assertSame([], preg_grep('/^e[a-z0-9]{15}$/D', $keys, \PREG_GREP_INVERT));
    }
}
