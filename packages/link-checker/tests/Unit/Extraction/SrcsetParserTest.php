<?php

declare(strict_types=1);

namespace Phil\LinkChecker\Tests\Unit\Extraction;

use Phil\LinkChecker\Extraction\SrcsetParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SrcsetParser::class)]
final class SrcsetParserTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<array{string, bool}>}>
     */
    public static function candidates(): iterable
    {
        yield 'one address' => ['a.png', [['a.png', false]]];
        yield 'descriptors' => ['a.png 1x, b.png 2x', [['a.png', false], ['b.png', false]]];
        yield 'widths and spaces' => ["  a.png 320w,\n\tb.png  640w  ", [['a.png', false], ['b.png', false]]];
        yield 'a comma inside an address' => ['a,b.png 1x, c.png 2x', [['a,b.png', false], ['c.png', false]]];
        yield 'an address closed by commas' => ['a.png,, b.png,c.png', [['a.png', false], ['b.png,c.png', false]]];
        yield 'a descriptor with parentheses' => ['a.png (min-width: 1px, x) 1x, b.png', [['a.png', true], ['b.png', false]]];
        yield 'an unbalanced closing parenthesis' => ['a.png ) 1x, b.png', [['a.png', true], ['b.png', false]]];
        yield 'an unclosed parenthesis' => ['a.png (1x, b.png', [['a.png', true]]];
        yield 'commas only' => [' , ,, ', []];
        yield 'empty' => ['', []];
        yield 'a trailing descriptor without comma' => ['a.png 2x', [['a.png', false]]];
        yield 'a form feed' => ["a.png\f2x,b.png", [['a.png', false], ['b.png', false]]];
        yield 'a carriage return' => ["a.png\r2x,b.png", [['a.png', false], ['b.png', false]]];
        yield 'a decimal density' => ['a.png 1.5x, b.png .5x, c.png 1e1x', [['a.png', false], ['b.png', false], ['c.png', false]]];
        yield 'a width and a height' => ['a.png 640w 480h', [['a.png', false]]];
        yield 'a width of zero' => ['a.png 0w, b.png 1w', [['a.png', true], ['b.png', false]]];
        yield 'a height of zero' => ['a.png 640w 0h', [['a.png', true]]];
        yield 'a negative density' => ['a.png -1x', [['a.png', true]]];
        yield 'a density without digits after the point' => ['a.png 1.x', [['a.png', true]]];
        yield 'a density and a width' => ['a.png 2x 640w', [['a.png', true]]];
        yield 'a width and a density' => ['a.png 640w 2x', [['a.png', true]]];
        yield 'a density and a height' => ['a.png 2x 480h', [['a.png', true]]];
        yield 'a height alone' => ['a.png 480h', [['a.png', true]]];
        yield 'two widths' => ['a.png 640w 320w', [['a.png', true]]];
        yield 'two densities' => ['a.png 1x 2x', [['a.png', true]]];
        yield 'a word' => ['a.png large', [['a.png', true]]];
        yield 'a width with a sign' => ['a.png +640w', [['a.png', true]]];
        yield 'digits around the width' => ['a.png 64a0w', [['a.png', true]]];
        yield 'a density with an exponent and text' => ['a.png 1e1ex', [['a.png', true]]];
        yield 'a unit alone' => ['a.png w', [['a.png', true]]];
    }

    /**
     * @param list<array{string, bool}> $expected
     */
    #[DataProvider('candidates')]
    public function testTheCandidatesAreReadAndTheDiscardedOnesMarked(string $srcset, array $expected): void
    {
        self::assertSame($expected, SrcsetParser::candidates($srcset, 10));
    }

    public function testAtMostTheLimitIsRead(): void
    {
        self::assertSame([['a', false], ['b', false]], SrcsetParser::candidates('a 1x, b 2x, c 3x', 2));
        self::assertSame([], SrcsetParser::candidates('a 1x', 0));
    }
}
