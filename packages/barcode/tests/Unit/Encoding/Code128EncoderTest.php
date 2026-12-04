<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Encoding;

use Phil\Barcode\Encoding\Code128Encoder;
use Phil\Barcode\Tests\Support\Decoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Code128Encoder::class)]
final class Code128EncoderTest extends TestCase
{
    public function testEverySymbolHasElevenModulesAndTheStopThirteen(): void
    {
        self::assertCount(107, Code128Encoder::PATTERNS);
        self::assertCount(107, array_unique(Code128Encoder::PATTERNS));

        foreach (Code128Encoder::PATTERNS as $value => $pattern) {
            self::assertSame(106 === $value ? 13 : 11, array_sum(array_map(\intval(...), str_split($pattern))), (string) $value);
        }
    }

    /**
     * @return iterable<string, array{string, list<int>}>
     */
    public static function symbols(): iterable
    {
        yield 'letters and digits in set B' => ['PJJ123C', [104, 48, 42, 42, 17, 18, 19, 35, 55, 106]];
        yield 'an even run of digits in set C' => ['1234567890', [105, 12, 34, 56, 78, 90, 85, 106]];
        yield 'a control character shifted from B' => ["ab\x01c", [104, 65, 66, 98, 65, 67, 57, 106]];
        yield 'two digits alone in B' => ['12', [105, 12, 43, 106]];
        yield 'one digit' => ['1', [104, 17, 18, 106]];
        yield 'an odd run of digits' => ['12345', [105, 12, 34, 100, 21, 83, 106]];
        yield 'control characters in A' => ["\x01\x02", [103, 65, 66, 64, 106]];
        yield 'a switch from C to B' => ['1234AB', [105, 12, 34, 100, 33, 34, 0, 106]];
        yield 'a switch from B to C' => ['AB123456', [104, 33, 34, 99, 12, 34, 56, 0, 106]];
        yield 'lower case and DEL' => ["a\x7F", [104, 65, 95, 0, 106]];
        yield 'a space in set A' => ["\x01 ", [103, 65, 0, 65, 106]];
        yield 'a control character shifted before a letter of both sets' => ["\x01Aa", [104, 98, 65, 33, 65, 73, 106]];
        yield 'a letter of both sets before a control character shifted' => ["aA\x01", [104, 65, 33, 98, 65, 68, 106]];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('symbols')]
    public function testTheSymbols(string $text, array $expected): void
    {
        $symbols = Code128Encoder::symbols($this->characters($text));

        self::assertSame(\array_slice($expected, 0, -2), \array_slice($symbols, 0, -2));
        self::assertSame([$text, \count($symbols)], Decoder::code128(Code128Encoder::modules($symbols)));
    }

    public function testFnc1IsTheSameSymbolInEverySet(): void
    {
        $f = Code128Encoder::FNC1;

        self::assertSame([105, 102, 1, 9], \array_slice(Code128Encoder::symbols([$f, 48, 49, 48, 57]), 0, 4));
        self::assertSame([104, 102, 33], \array_slice(Code128Encoder::symbols([$f, 65]), 0, 3));
        self::assertSame([103, 102, 64], \array_slice(Code128Encoder::symbols([$f, 0]), 0, 3));
        self::assertSame("\x1D10\x1DAB", Decoder::code128(Code128Encoder::modules(Code128Encoder::symbols([$f, 49, 48, $f, 65, 66])))[0]);
    }

    public function testTheChoiceIsTheShortest(): void
    {
        $alphabet = ['0', '1', '2', 'A', 'a', "\x01", "\x1D"];
        $state = 7;

        for ($run = 0; $run < 400; ++$run) {
            $text = '';
            $length = 1 + $run % 9;

            for ($i = 0; $i < $length; ++$i) {
                $state = ($state * 1_103_515_245 + 12345) % 2_147_483_648;
                $text .= $alphabet[$state % \count($alphabet)];
            }

            $characters = $this->characters($text);
            $symbols = Code128Encoder::symbols($characters);

            self::assertSame($this->fewest($characters), \count($symbols) - 2, bin2hex($text));
            self::assertSame($text, Decoder::code128(Code128Encoder::modules($symbols))[0]);
        }
    }

    public function testTheModulesOfASymbol(): void
    {
        self::assertSame('11010010000', Code128Encoder::modules([104]));
        self::assertSame('1100011101011', Code128Encoder::modules([106]));
    }

    /**
     * @return non-empty-list<int<0, 255>>
     */
    private function characters(string $text): array
    {
        $characters = array_map(\ord(...), str_split($text));
        self::assertNotSame([], $characters);

        return $characters;
    }

    /**
     * The fewest symbols, start included, check and stop left out, by a search over every way of writing the text.
     *
     * @param list<int<0, 255>> $c
     */
    private function fewest(array $c): int
    {
        $memo = [];

        return 1 + min(self::best($c, 0, 'A', $memo), self::best($c, 0, 'B', $memo), self::best($c, 0, 'C', $memo));
    }

    /**
     * The fewest symbols that write the text from `$i` on, in `$set`.
     *
     * @param list<int<0, 255>>  $c
     * @param array<string, int> $memo
     */
    private static function best(array $c, int $i, string $set, array &$memo): int
    {
        if ($i === \count($c)) {
            return 0;
        }

        $key = $i.$set;

        if (!isset($memo[$key])) {
            $options = [\PHP_INT_MAX >> 4];

            foreach (['A', 'B', 'C'] as $target) {
                $switch = $target === $set ? 0 : 1;

                if ('C' === $target) {
                    if (isset($c[$i + 1]) && 1 === preg_match('/^\d\d$/D', \chr($c[$i]).\chr($c[$i + 1]))) {
                        $options[] = $switch + 1 + self::best($c, $i + 2, 'C', $memo);
                    }

                    continue;
                }

                $other = 'A' === $target ? 'B' : 'A';

                if (self::in($c[$i], $target)) {
                    $options[] = $switch + 1 + self::best($c, $i + 1, $target, $memo);
                } elseif (self::in($c[$i], $other)) {
                    $options[] = $switch + 2 + self::best($c, $i + 1, $target, $memo);
                }
            }

            $memo[$key] = min($options);
        }

        return $memo[$key];
    }

    private static function in(int $character, string $set): bool
    {
        return 'A' === $set ? $character < 96 : $character >= 32;
    }

    public function testTheChoiceIsTheShortestAtTheEdgesOfTheSets(): void
    {
        // The space opens set B, the underscore closes set A, the grave accent opens what A cannot hold.
        $alphabet = [' ', '_', '`', 'a', "\x01", "\x1F", '0', '1'];
        $state = 11;

        for ($run = 0; $run < 400; ++$run) {
            $text = '';
            $length = 1 + $run % 9;

            for ($i = 0; $i < $length; ++$i) {
                $state = ($state * 1_103_515_245 + 12345) % 2_147_483_648;
                $text .= $alphabet[$state % \count($alphabet)];
            }

            $characters = $this->characters($text);
            $symbols = Code128Encoder::symbols($characters);

            self::assertSame($this->fewest($characters), \count($symbols) - 2, bin2hex($text));
            self::assertSame($text, Decoder::code128(Code128Encoder::modules($symbols))[0]);
        }
    }

    public function testFnc1CostsOneSymbolInSetC(): void
    {
        $f = Code128Encoder::FNC1;

        self::assertSame([105, 102, 12, 102, 34], \array_slice(Code128Encoder::symbols([$f, 49, 50, $f, 51, 52]), 0, -2));
        self::assertSame([105, 12, 102, 34, 102, 100, 33], \array_slice(Code128Encoder::symbols([49, 50, $f, 51, 52, $f, 65]), 0, -2));
    }
}
