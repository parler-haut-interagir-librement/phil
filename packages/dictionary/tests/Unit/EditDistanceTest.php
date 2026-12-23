<?php

declare(strict_types=1);

namespace Phil\Dictionary\Tests\Unit;

use Phil\Dictionary\EditDistance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EditDistance::class)]
final class EditDistanceTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function distances(): iterable
    {
        yield 'the same word' => ['dragon', 'dragon', 0];
        yield 'two empty words' => ['', '', 0];
        yield 'from nothing' => ['', 'orc', 3];
        yield 'to nothing' => ['orc', '', 3];
        yield 'an insertion' => ['elfe', 'elfes', 1];
        yield 'a deletion' => ['nains', 'nain', 1];
        yield 'a substitution' => ['mage', 'page', 1];
        yield 'an accent counted as one character' => ['epee', 'épée', 2];
        yield 'two adjacent characters swapped' => ['dargon', 'dragon', 1];
        yield 'a swap at the start' => ['ab', 'ba', 1];
        yield 'a swap at the end' => ['orce', 'orec', 1];
        yield 'a swap of accented characters' => ['éè', 'èé', 1];
        yield 'characters swapped from afar' => ['abc', 'cba', 2];
        yield 'a word edited once more after a swap' => ['ca', 'abc', 3];
        yield 'two swaps' => ['abcd', 'badc', 2];
        yield 'a longer distance' => ['kitten', 'sitting', 3];
        yield 'a word unlike another' => ['gobelin', 'troll', 6];
    }

    #[DataProvider('distances')]
    public function testTheDistanceCountsTheEditsBetweenTwoWords(string $from, string $to, int $distance): void
    {
        self::assertSame($distance, EditDistance::between($from, $to));
        self::assertSame($distance, EditDistance::between($to, $from));
    }
}
