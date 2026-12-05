<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Tests\Unit\Normalizer;

use Phil\DuplicateDetector\Normalizer\Casefold;
use Phil\DuplicateDetector\Normalizer\DigitsOnly;
use Phil\DuplicateDetector\Normalizer\NormalizerInterface;
use Phil\DuplicateDetector\Normalizer\StripAccents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Casefold::class)]
#[CoversClass(StripAccents::class)]
#[CoversClass(DigitsOnly::class)]
final class NormalizersTest extends TestCase
{
    /**
     * @return iterable<string, array{NormalizerInterface, string, string}>
     */
    public static function known(): iterable
    {
        yield 'casefold, case and spaces' => [new Casefold(), "  Marie \t CURIE ", 'marie curie'];
        yield 'casefold, accented capitals' => [new Casefold(), 'ÉLODIE', 'élodie'];
        yield 'casefold, unicode spaces' => [new Casefold(), "a\u{A0}\u{2003}b\u{3000}", 'a b'];
        yield 'casefold, empty' => [new Casefold(), '', ''];
        yield 'strip accents' => [new StripAccents(), 'Hélène Côté', 'Helene Cote'];
        yield 'strip accents, decomposed' => [new StripAccents(), "Ame\u{301}lie", 'Amelie'];
        yield 'strip accents, a cedilla and a diaeresis' => [new StripAccents(), 'Françoise Noël', 'Francoise Noel'];
        yield 'strip accents, letters that are not a base and a mark' => [new StripAccents(), 'Straße Øre', 'Straße Øre'];
        yield 'strip accents, composed back' => [new StripAccents(), "\u{1100}\u{1161}", "\u{AC00}"];
        yield 'digits only' => [new DigitsOnly(), '+1 (514) 555-0199', '15145550199'];
        yield 'digits only, not other digits' => [new DigitsOnly(), '٣4', '4'];
        yield 'digits only, none' => [new DigitsOnly(), 'none', ''];
    }

    #[DataProvider('known')]
    public function testKnownValues(NormalizerInterface $normalizer, string $value, string $expected): void
    {
        self::assertSame($expected, $normalizer->normalize($value));
    }
}
