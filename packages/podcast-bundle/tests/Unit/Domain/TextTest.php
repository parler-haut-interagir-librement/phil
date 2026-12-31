<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\PodcastBundle\Domain\Enum\Refusal;
use Phil\PodcastBundle\Domain\Text;
use Phil\PodcastBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\Url\Exception\UrlException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    use AssertsRefusal;

    public function testALineIsTrimmedAndLosesWhatDoesNotShow(): void
    {
        self::assertSame('a b c', Text::line(" a\0\nb\u{202E}c\u{2066} ", 6));
        self::assertSame('é', Text::line('é', 1));
        self::assertSame("a\u{200D}b", Text::line("a\u{200D}b", 3));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLines(): iterable
    {
        yield 'none' => [''];
        yield 'blank' => [" \t\u{202E} "];
        yield 'one character too many' => ['ééé'];
        yield 'not UTF-8' => ["\xFF"];
    }

    #[DataProvider('refusedLines')]
    public function testALineIsRefused(string $value): void
    {
        self::assertRefused(Refusal::Line, static fn (): string => Text::line($value, 2), ['%max%' => 2]);
    }

    public function testABlankLineOrTextMayBeNone(): void
    {
        self::assertNull(Text::optionalLine(null, 5));
        self::assertNull(Text::optionalLine("  \n", 5));
        self::assertSame('a', Text::optionalLine(' a ', 1));
        self::assertNull(Text::optionalText(null, 5));
        self::assertNull(Text::optionalText("  \n", 5));
        self::assertSame('a', Text::optionalText(' a ', 1));
        self::assertNull(Text::optionalAddress(null));
        self::assertNull(Text::optionalAddress('  '));
        self::assertSame('https://site.example/a', Text::optionalAddress(' https://SITE.example/a '));
    }

    public function testATextKeepsItsLines(): void
    {
        self::assertSame("a\n\nb\n\tc", Text::text(" a\r\n\r\nb\r\tc\x07\u{202E} ", 7));
        self::assertSame('éé', Text::text('éé', 2));
    }

    #[DataProvider('refusedLines')]
    public function testATextIsRefused(string $value): void
    {
        self::assertRefused(Refusal::Text, static fn (): string => Text::text($value, 2), ['%max%' => 2]);
    }

    public function testASlug(): void
    {
        $longest = str_repeat('a', 100);
        self::assertSame([$longest, 'a-1-b', '0'], array_map(Text::slug(...), [$longest, 'a-1-b', '0']));

        foreach ([$longest.'a', '-a', 'a-', 'a--b', 'É', 'A', '', "a\n", 'a_b'] as $refused) {
            self::assertRefused(Refusal::Slug, static fn (): string => Text::slug($refused), ['%max%' => 100]);
        }
    }

    public function testAnIdentifier(): void
    {
        self::assertSame('917393e3-1b1e-5cef-ace4-edaa54e1f810', Text::uuid('917393E3-1B1E-5CEF-ACE4-EDAA54E1F810'));
        self::assertRefused(Refusal::Identifier, static fn (): string => Text::uuid('917393e3'));
    }

    public function testTheGuidOfAnotherFeedIsKeptToTheLetter(): void
    {
        $longest = str_repeat('é', 2048);
        self::assertSame([$longest, ' A b ', '0', 'É'], array_map(Text::guid(...), [$longest, ' A b ', '0', 'É']));

        foreach ([$longest.'a', '', '   ', "a\nb", "a\n", "\xFF"] as $refused) {
            self::assertRefused(Refusal::Identifier, static fn (): string => Text::guid($refused));
        }
    }

    public function testALanguage(): void
    {
        $longest = 'fr-'.implode('-', array_fill(0, 4, 'abcdefg'));
        self::assertSame(34, \strlen($longest));
        self::assertSame(['fr', 'fr-CA', 'zh-Hant', $longest.'', 'fra-'.substr($longest, 3)], array_map(Text::language(...), ['fr', 'fr-CA', 'zh-Hant', $longest, 'fra-'.substr($longest, 3)]));

        foreach (['fr-CA-x-local', 'en-X-a-b', 'en-u-hc-h12-t-fr'] as $extended) {
            self::assertSame($extended, Text::language($extended));
        }

        foreach (['', 'f', 'fran', 'fr_CA', 'fr-', 'fr-é', 'fr-x', 'fr-u', 'fr-u-a', 'fr-x-local-u_a', "fr\n", 'fr-CA-'.implode('-', array_fill(0, 3, 'abcdefgh')).'-abc'] as $refused) {
            self::assertRefused(Refusal::Language, static fn (): string => Text::language($refused));
        }
    }

    public function testAnAddressIsPublic(): void
    {
        self::assertSame('https://site.example/%c3%a9?a=1#b', Text::address(' https://SITE.example:443/%c3%a9?a=1#b '));

        foreach (['', 'site.example', '//site.example', 'ftp://site.example/', 'javascript:alert(1)', 'https://ada:secret@site.example/', 'https://127.0.0.1/', 'https://localhost/'] as $refused) {
            self::assertInstanceOf(UrlException::class, self::assertRefused(Refusal::Link, static fn (): string => Text::address($refused))->getPrevious());
        }
    }

    public function testAListIsBounded(): void
    {
        self::assertSame([1, 2], Text::atMost([1, 2], 2));
        self::assertRefused(Refusal::TooMany, static fn (): array => Text::atMost([1, 2, 3], 2), ['%max%' => 2]);
    }

    public function testAnInstantIsKeptInUtcToTheSecond(): void
    {
        self::assertSame('2027-03-20T16:00:01.000000+00:00', Text::utc(new DateTimeImmutable('2027-03-20 12:00:01.999999-04:00'))->format('Y-m-d\TH:i:s.uP'));
    }
}
