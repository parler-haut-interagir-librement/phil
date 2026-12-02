<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Domain;

use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Phil\GlossaryBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GlossaryScope::class)]
final class GlossaryScopeTest extends TestCase
{
    use AssertsThrown;

    public function testAScopeKeepsItsGlossaryAndLocale(): void
    {
        $scope = GlossaryScope::of('rules_2-e', 'fr_CA');

        self::assertSame('rules_2-e', $scope->glossary);
        self::assertSame('fr_CA', $scope->locale);
        self::assertSame('rules_2-e.fr_CA', $scope->key());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        yield 'language' => ['fr'];
        yield 'three letters' => ['haw'];
        yield 'region with hyphen' => ['en-GB'];
        yield 'script and region' => ['zh_Hant_TW'];
    }

    #[DataProvider('locales')]
    public function testALocale(string $locale): void
    {
        self::assertSame($locale, GlossaryScope::of('default', $locale)->locale);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refused(): iterable
    {
        yield 'empty glossary' => ['', 'fr', 'A glossary key'];
        yield 'uppercase glossary' => ['Default', 'fr', 'A glossary key'];
        yield 'long glossary' => ['a'.str_repeat('b', 64), 'fr', 'A glossary key'];
        yield 'glossary with newline' => ["default\n", 'fr', 'A glossary key'];
        yield 'empty locale' => ['default', '', 'A locale'];
        yield 'one letter' => ['default', 'f', 'A locale'];
        yield 'four letters' => ['default', 'fren', 'A locale'];
        yield 'locale with newline' => ['default', "fr\n", 'A locale'];
        yield 'too many subtags' => ['default', 'en_a_b_c_d', 'A locale'];
        yield 'too long' => ['default', 'en_abcdefgh_abcdefgh', 'A locale'];
    }

    #[DataProvider('refused')]
    public function testARefusedScope(string $glossary, string $locale, string $message): void
    {
        self::assertThrown(InvalidTerm::class, $message, static fn (): mixed => GlossaryScope::of($glossary, $locale));
    }

    public function testTheLongestGlossaryKeyIsSixtyFourCharacters(): void
    {
        self::assertSame(64, \strlen(GlossaryScope::of('a'.str_repeat('b', 63), 'fr')->glossary));
    }

    /**
     * Fifty distinct letters outside ASCII, to see where a message is cut.
     */
    private static function letters(): string
    {
        return implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 49)));
    }

    public function testTheMessagesQuoteTheFirstFortyCharacters(): void
    {
        $first = implode('', array_map(static fn (int $i): string => mb_chr(0x100 + $i), range(0, 39)));

        self::assertThrown(InvalidTerm::class, 'starting with a letter or a digit; "'.$first.'" is not.', static fn (): mixed => GlossaryScope::of(self::letters(), 'fr'));
        self::assertThrown(InvalidTerm::class, 'as "fr" or "fr_CA"; "'.$first.'" is not.', static fn (): mixed => GlossaryScope::of('default', self::letters()));
    }

    public function testTheLongestLocaleIsSixteenCharacters(): void
    {
        self::assertSame('en_abcdefgh_abcd', GlossaryScope::of('default', 'en_abcdefgh_abcd')->locale);
    }
}
