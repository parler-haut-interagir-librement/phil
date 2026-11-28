<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Unit;

use Phil\Competencies\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function identifiers(): iterable
    {
        yield 'plain' => ['comp-1', null];
        yield 'a URI' => ['https://case.example/uri/0c9e', null];
        yield 'empty' => ['', 'is empty'];
        yield 'blank' => ["  \t", 'is empty'];
        yield '255 bytes' => [str_repeat('a', 255), null];
        yield '256 bytes' => [str_repeat('a', 256), 'is longer than 255 bytes'];
        yield 'not UTF-8' => ["a\xC3", 'is not UTF-8'];
        yield 'a line break' => ["a\nb", 'holds a control character'];
        yield 'a tab' => ["a\tb", 'holds a control character'];
        yield 'DEL' => ["a\x7Fb", 'holds a control character'];
        yield 'NUL' => ["a\x00b", 'holds a control character'];
        yield 'unit separator' => ["a\x1Fb", 'holds a control character'];
        yield 'accents' => ['compétence', null];
    }

    #[DataProvider('identifiers')]
    public function testAnIdentifierIsCheckedWithItsProblemNamed(string $value, ?string $problem): void
    {
        self::assertSame($problem, Text::identifierProblem($value));
    }

    /**
     * @return iterable<string, array{string, int, bool, ?string}>
     */
    public static function texts(): iterable
    {
        yield 'plain' => ['Reads a map', 20, true, null];
        yield 'empty and required' => [' ', 20, true, 'is empty'];
        yield 'empty and optional' => ['', 20, false, null];
        yield 'at the bound' => [str_repeat('é', 10), 20, false, null];
        yield 'one byte over' => [str_repeat('a', 21), 20, false, 'is longer than 20 bytes'];
        yield 'line breaks and tabs' => ["a\r\nb\tc", 20, true, null];
        yield 'a vertical tab' => ["a\x0Bb", 20, true, 'holds a control character'];
        yield 'a form feed' => ["a\x0Cb", 20, true, 'holds a control character'];
        yield 'a backspace' => ["a\x08b", 20, true, 'holds a control character'];
        yield 'shift out' => ["a\x0Eb", 20, true, 'holds a control character'];
        yield 'DEL' => ["a\x7F", 20, true, 'holds a control character'];
        yield 'not UTF-8' => ["\xFF", 20, true, 'is not UTF-8'];
    }

    #[DataProvider('texts')]
    public function testATextIsCheckedWithItsProblemNamed(string $value, int $max, bool $required, ?string $problem): void
    {
        self::assertSame($problem, Text::textProblem($value, $max, $required));
    }
}
