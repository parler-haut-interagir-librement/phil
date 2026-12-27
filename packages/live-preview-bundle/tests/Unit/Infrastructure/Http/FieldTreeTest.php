<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Tests\Unit\Infrastructure\Http;

use Phil\LivePreviewBundle\Application\Exception\InvalidPreview;
use Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge;
use Phil\LivePreviewBundle\Infrastructure\Http\FieldTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FieldTree::class)]
#[CoversClass(InvalidPreview::class)]
#[CoversClass(PreviewTooLarge::class)]
final class FieldTreeTest extends TestCase
{
    /**
     * @param list<array{string, string}> $pairs
     */
    #[DataProvider('forms')]
    public function testTheFieldsAreReadAsPhpReadsAForm(array $pairs): void
    {
        parse_str(implode('&', array_map(static fn (array $pair): string => urlencode($pair[0]).'='.urlencode($pair[1]), $pairs)), $expected);

        self::assertSame($expected, FieldTree::fromPairs($pairs, 100));
    }

    /**
     * @return iterable<string, array{list<array{string, string}>}>
     */
    public static function forms(): iterable
    {
        yield 'no field' => [[]];
        yield 'one level' => [[['a', '1'], ['b', ''], ['a', '2']]];
        yield 'nested' => [[['a[b]', '1'], ['a[c][d]', '2'], ['a[b]', '3']]];
        yield 'lists' => [[['a[]', '1'], ['a[]', '2'], ['a[][b]', '3'], ['a[][b]', '4']]];
        yield 'numbers' => [[['a[0][b]', '1'], ['a[0][c]', '2'], ['a[7]', '3'], ['a[]', '4'], ['0', '5'], ['a[-5]', '6'], ['a[]', '7'], ['a[01]', '8']]];
        yield 'a collection numbered by the time' => [[['a[1766620800000][name]', 'Ada'], ['a[1766620800001][name]', 'Bob'], ['a[]', 'last']]];
        yield 'dots and spaces' => [[['a.b c', '1'], ['a.b[c.d e]', '2'], ['  a', '3']]];
        yield 'a value then a list' => [[['a', '1'], ['a[]', '2'], ['b[c]', '3'], ['b[c][d]', '4']]];
        yield 'a list then a value' => [[['a[]', '1'], ['a[]', '2'], ['a', '3']]];
        yield 'text' => [[['a', "Où ?\r\n<b> & \"c\"\0"], ['é[ü]', '[x]']]];
        yield 'the highest number' => [[['a[9223372036854775806]', '1'], ['a[]', '2']]];
        yield 'sixteen levels' => [[['a'.str_repeat('[b]', 15), '1']]];
    }

    #[DataProvider('refused')]
    public function testWhatNoFormGivesIsRefused(mixed $pairs, string $message): void
    {
        $this->expectExceptionObject(InvalidPreview::because($message));
        FieldTree::fromPairs($pairs, 100);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function refused(): iterable
    {
        $list = 'The fields are a list of names and values.';
        yield 'nothing' => [null, $list];
        yield 'an object' => [['a' => ['b', 'c']], $list];
        yield 'a field that is no pair' => [['ab'], $list];
        yield 'a name alone' => [[['a']], $list];
        yield 'a value that is no string' => [[['a', 1]], $list];
        yield 'a name that is no string' => [[[1, 'a']], $list];

        foreach (['', '  ', 'a[b', 'a]b', '[a]', 'a[b]c', 'a[[b]]', "a\n[", "a[b]\n", "a\0", "a[\0]"] as $name) {
            yield 'the name '.json_encode($name) => [[[$name, '1']], 'The name of a field is not one a form gives.'];
        }

        yield 'seventeen levels' => [[['a'.str_repeat('[b]', 16), '1']], 'The name of a field has 16 levels at most.'];
        yield 'nothing after the highest number' => [[['a[9223372036854775807]', '1'], ['a[]', '2']], 'The number of a field is too high.'];
    }

    public function testAFieldTooManyIsRefusedRatherThanDropped(): void
    {
        self::assertSame(['a' => ['1', '2']], FieldTree::fromPairs([['a[]', '1'], ['a[]', '2']], 2));

        $this->expectExceptionObject(PreviewTooLarge::fields(2));
        FieldTree::fromPairs([['a[]', '1'], ['a[]', '2'], ['a[]', '3']], 2);
    }

    /**
     * Copied for each field, a list twice as long took four times as long.
     */
    public function testALongListIsReadInOnePass(): void
    {
        $pairs = array_fill(0, 100_000, ['a[b][]', 'x']);
        $start = hrtime(true);

        self::assertSame(['a' => ['b' => array_fill(0, 100_000, 'x')]], FieldTree::fromPairs($pairs, 100_000));
        self::assertLessThan(2_000_000_000, hrtime(true) - $start);
    }
}
