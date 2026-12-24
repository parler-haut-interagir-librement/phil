<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\Exception\InvalidLexicalData;
use Phil\Dictionary\IpaValidator;
use Phil\Dictionary\UnexpectedSign;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IpaValidator::class)]
#[CoversClass(UnexpectedSign::class)]
final class IpaValidatorTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function transcriptions(): iterable
    {
        yield 'phonemic, with syllable breaks' => ['/a.vɔ.ka/'];
        yield 'phonetic, with stress and aspiration' => ['[ˈtʰɔm.ˌkæt]'];
        yield 'a nasal vowel, its tilde combining' => ['/ɛ̃.fɑ̃/'];
        yield 'a tie bar and length' => ['/t͡ʃiːz/'];
        yield 'a precomposed tone mark' => ['/mā.mà/'];
        yield 'a contour tone and tone letters' => ['/ma᷄ ma˥˩/'];
        yield 'groups and linking' => ['/ˈvu‿zɛt | ʒə ‖ ʁi/'];
        yield 'clicks and Greek letters' => ['[ǀa ǃa βaθaχa]'];
        yield 'silent articulation and superscripts' => ['[(ə)tⁿ ᵐba]'];
        yield 'down and up steps, global rise and fall' => ['[ꜜa ꜛa ↗a ↘a ↑a ↓a]'];
        yield 'letters of the Latin supplements' => ['/çøœðħŋⱱ/'];
        yield 'phonetic extensions' => ['[ᵊ ᵑ ᵻ ᵿ ᶿ]'];
    }

    #[DataProvider('transcriptions')]
    public function testATranscriptionTheIpaWritesIsValid(string $transcription): void
    {
        self::assertSame([], IpaValidator::unexpectedSigns($transcription));
        self::assertTrue(IpaValidator::isValid($transcription));
    }

    public function testAKeyboardApostropheIsShownWithTheStressMarkItStandsFor(): void
    {
        $signs = IpaValidator::unexpectedSigns("/a'vɔ:ka,/");

        self::assertEquals([
            new UnexpectedSign("'", "'", 'U+0027', 2, 'ˈ'),
            new UnexpectedSign(':', ':', 'U+003A', 5, 'ː'),
            new UnexpectedSign(',', ',', 'U+002C', 8, 'ˌ'),
        ], $signs);
        self::assertFalse(IpaValidator::isValid("/a'vɔka/"));
    }

    public function testTheWholeLetterIsShownAroundAnUnexpectedSign(): void
    {
        $signs = IpaValidator::unexpectedSigns("/drÃ\u{301}g0n/");

        self::assertEquals([
            new UnexpectedSign("Ã\u{301}", 'A', 'U+0041', 3),
            new UnexpectedSign('0', '0', 'U+0030', 5),
        ], $signs);
    }

    public function testOnlyTheFirstUnexpectedSignOfAClusterIsNamed(): void
    {
        self::assertEquals([new UnexpectedSign('€', '€', 'U+20AC', 0)], IpaValidator::unexpectedSigns('€'));
        self::assertEquals([new UnexpectedSign("A\u{20DD}", 'A', 'U+0041', 0)], IpaValidator::unexpectedSigns("A\u{20DD}"));
    }

    public function testADiacriticWithoutALetterIsUnexpected(): void
    {
        self::assertEquals([new UnexpectedSign("\u{303}", "\u{303}", 'U+0303', 0)], IpaValidator::unexpectedSigns("\u{303}a"));
        self::assertEquals([new UnexpectedSign(" \u{303}", "\u{303}", 'U+0303', 1)], IpaValidator::unexpectedSigns("a \u{303}"));
        self::assertSame([], IpaValidator::unexpectedSigns("a\u{303} a"));
    }

    public function testABlankTranscriptionIsNotValid(): void
    {
        self::assertSame([], IpaValidator::unexpectedSigns(''));
        self::assertFalse(IpaValidator::isValid(''));
        self::assertFalse(IpaValidator::isValid('  '));
    }

    public function testATranscriptionThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidLexicalData::class);
        $this->expectExceptionMessageIs('A pronunciation is written in UTF-8.');

        IpaValidator::unexpectedSigns("/a\xFF/");
    }
}
