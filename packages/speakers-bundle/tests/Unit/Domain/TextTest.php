<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Domain;

use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Text;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Refused;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(InputRefused::class)]
#[CoversClass(NotFound::class)]
#[CoversClass(Refusal::class)]
final class TextTest extends TestCase
{
    use Refused;

    #[DataProvider('lines')]
    public function testALine(string $typed, string $kept): void
    {
        self::assertSame($kept, Text::line($typed, 10));
        self::assertSame($kept, Text::optionalLine($typed, 10));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lines(): iterable
    {
        yield 'one character' => ['a', 'a'];
        yield 'as many as the bound, not bytes' => ['éééééééééé', 'éééééééééé'];
        yield 'spaces around' => ["  a \t", 'a'];
        yield 'a line break' => ["a\r\nb", 'a b'];
        yield 'a NUL byte' => ["a\0b", 'a b'];
        yield 'direction marks' => ["a\u{202E}b\u{2066}c", 'a b c'];
        yield 'a separator of lines, of paragraphs' => ["a\u{2028}b\u{2029}c", 'a b c'];
        yield 'an emoji of several characters' => ['👩‍💻', '👩‍💻'];
    }

    #[DataProvider('linesRefused')]
    public function testALineRefused(string $typed): void
    {
        self::assertRefused(Refusal::Line, static fn (): string => Text::line($typed, 10), ['%max%' => 10]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function linesRefused(): iterable
    {
        yield 'nothing' => [''];
        yield 'spaces' => ['   '];
        yield 'control characters' => ["\0\x07\n"];
        yield 'characters that show nothing' => ["\u{200B}\u{00A0}\u{2060}"];
        yield 'one character too many' => ['aaaaaaaaaaa'];
        yield 'not UTF-8' => ["a\xFF"];
    }

    public function testABlankLineIsNone(): void
    {
        self::assertNull(Text::optionalLine(null, 10));
        self::assertNull(Text::optionalLine(" \t ", 10));
        self::assertRefused(Refusal::Line, static fn (): ?string => Text::optionalLine('aaaaaaaaaaa', 10), ['%max%' => 10]);
    }

    public function testAText(): void
    {
        self::assertNull(Text::optionalText(null, 10));
        self::assertNull(Text::optionalText("\r\n  ", 10));
        self::assertNull(Text::optionalText("\x07\u{202E}\x08", 10));
        self::assertSame("a\n\tb\nc", Text::optionalText(" a\r\n\tb\rc\n", 10));
        self::assertSame('abcd', Text::optionalText("a\0\x07b\u{202A}\u{202E}c\u{2069}d", 10));
        self::assertSame('éééééééééé', Text::optionalText('éééééééééé', 10));
        self::assertRefused(Refusal::Text, static fn (): ?string => Text::optionalText('aaaaaaaaaaa', 10), ['%max%' => 10]);
        self::assertRefused(Refusal::Text, static fn (): ?string => Text::optionalText("a\xFF", 10), ['%max%' => 10]);
    }

    public function testAnIdentifier(): void
    {
        $longest = 'a'.str_repeat('-', 63);

        foreach (['a', 'Z9', 'spring-2027_v1.2', $longest] as $identifier) {
            self::assertSame($identifier, Text::identifier($identifier));
        }

        foreach (['', '-a', '.a', $longest.'a', "a\n", "a\0", 'a b', 'é'] as $wrong) {
            self::assertRefused(Refusal::Identifier, static fn (): string => Text::identifier($wrong));
        }
    }

    public function testAUuid(): void
    {
        self::assertSame('0192d3a4-5b6c-7def-8123-456789abcdef', Text::uuid('0192D3A4-5B6C-7DEF-8123-456789ABCDEF'));
        self::assertRefused(Refusal::Identifier, static fn (): string => Text::uuid('0192d3a4'));
    }

    public function testAKeyOfTheTables(): void
    {
        foreach (['0192d3a4-5b6c-7def-8123-456789abcdef', 'spring_2027', '!~', str_repeat('a', 64)] as $key) {
            self::assertTrue(Text::isKey($key), $key);
        }

        foreach (['', "spring\0", "\0spring", "spring\n", 'a b', "a\x7F", 'é', "\xFF", str_repeat('a', 65)] as $wrong) {
            self::assertFalse(Text::isKey($wrong), bin2hex($wrong));
        }
    }

    public function testALocale(): void
    {
        self::assertNull(Text::locale(null));
        self::assertNull(Text::locale(''));

        foreach (['fr', 'fil', 'fr_CA', 'zh-Hant-TW', 'zh_Hant_TW', 'abc-1234567-1234'] as $locale) {
            self::assertSame($locale, Text::locale($locale));
        }

        foreach (['f', 'FR', 'fr_', 'fr_C', 'abc-1234567-12345', 'abc-12345678-12345678', "fr\n", 'xfr-!', 'a-b-c-d', 'fr-ab-cd-ef'] as $wrong) {
            self::assertRefused(Refusal::Locale, static fn (): ?string => Text::locale($wrong));
        }
    }

    public function testATimezone(): void
    {
        foreach (['America/Toronto', 'UTC', 'Asia/Kathmandu', 'US/Eastern'] as $timezone) {
            self::assertSame($timezone, Text::timezone($timezone)->getName());
        }

        foreach (['', 'Mars/Phobos', '+05:00', 'EDT', str_repeat('a', 65), "UTC\0"] as $wrong) {
            self::assertRefused(Refusal::Timezone, static fn (): mixed => Text::timezone($wrong));
        }
    }

    public function testAnInstantIsKeptInUtcToTheSecond(): void
    {
        self::assertSame('2027-04-10T13:00:07.000000+00:00', Text::utc(World::moment('2027-04-10 09:00:07.654321'))->format('Y-m-d\TH:i:s.uP'));
    }

    public function testARefusalNamesItsRuleAndNeverWhatWasTyped(): void
    {
        $refused = InputRefused::because(Refusal::TooManyLinks, ['%max%' => 10]);

        self::assertSame('Refused: too_many_links.', $refused->getMessage());
        self::assertSame('refusal.too_many_links', $refused->refusal->translationKey());
    }

    /**
     * Each refusal has its sentence, and each sentence its refusal, in both languages.
     */
    #[DataProvider('languages')]
    public function testTheSentencesOfTheRefusals(string $language): void
    {
        $catalog = require \dirname(__DIR__, 3).'/translations/phil_speakers.'.$language.'.php';
        self::assertIsArray($catalog);
        $sentences = array_values(array_filter(array_keys($catalog), static fn (int|string $key): bool => str_starts_with((string) $key, 'refusal.')));

        self::assertEqualsCanonicalizing(array_map(static fn (Refusal $one): string => $one->translationKey(), Refusal::cases()), $sentences);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function languages(): iterable
    {
        yield 'English' => ['en'];
        yield 'French' => ['fr'];
    }
}
