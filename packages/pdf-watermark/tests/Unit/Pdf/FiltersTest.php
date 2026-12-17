<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit\Pdf;

use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Filters;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Filters::class)]
#[CoversClass(UnreadablePdf::class)]
final class FiltersTest extends TestCase
{
    public function testAStreamWithoutAFilterIsKeptAsItIs(): void
    {
        self::assertSame('raw', Filters::decode(new Stream(new Dictionary(), 'raw')));
        self::assertSame('raw', Filters::decode(new Stream(new Dictionary(['Filter' => []]), 'raw')));
    }

    public function testFlateDecodeInflates(): void
    {
        $data = random_bytes(10_000);

        self::assertSame($data, Filters::decode($this->flate($data)));
        self::assertSame($data, Filters::decode(new Stream(new Dictionary(['Filter' => [new Name('FlateDecode')], 'DecodeParms' => [null]]), (string) gzcompress($data))));
        self::assertSame('', Filters::decode($this->flate('')));
    }

    public function testTheParametersOfAOneFilterChainAreItsFirst(): void
    {
        $parameters = new Dictionary(['Predictor' => 12, 'Columns' => 1]);
        $data = (string) gzcompress("\x00\x05\x02\x01");

        self::assertSame("\x05\x06", Filters::decode(new Stream(new Dictionary(['Filter' => [new Name('FlateDecode')], 'DecodeParms' => [$parameters]]), $data)));
        self::assertSame("\x05\x06", Filters::decode(new Stream(new Dictionary(['Filter' => [new Name('FlateDecode')], 'DecodeParms' => $parameters]), $data)));
    }

    public function testADamagedStreamRaisesNoWarning(): void
    {
        error_clear_last();

        try {
            Filters::decode(new Stream(new Dictionary(['Filter' => new Name('FlateDecode')]), 'not compressed at all'));
        } catch (UnreadablePdf) {
        }

        self::assertNull(error_get_last());
    }

    public function testWidePixelsTakeTheirLeftNeighbourAPixelAway(): void
    {
        // Two pixels of four 16-bit colours: eight bytes a pixel.
        $parameters = ['Predictor' => 12, 'Columns' => 2, 'Colors' => 4, 'BitsPerComponent' => 16];

        self::assertSame(str_repeat("\x01", 8).str_repeat("\x02", 8), Filters::decode($this->flate("\x01".str_repeat("\x01", 16), $parameters)));
    }

    public function testBytesAfterTheCompressedDataAreLeftOut(): void
    {
        self::assertSame('hello', Filters::decode(new Stream(new Dictionary(['Filter' => new Name('FlateDecode')]), gzcompress('hello')."\r\n")));
    }

    public function testADamagedStreamIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a compressed stream is damaged.');

        Filters::decode(new Stream(new Dictionary(['Filter' => new Name('FlateDecode')]), 'not compressed at all'));
    }

    public function testADamageAfterTheFirstChunkIsRefused(): void
    {
        $compressed = (string) gzcompress(random_bytes(20_000), 0);
        $compressed[5000] = "\xFF";
        $compressed[5001] = "\xFF";

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a compressed stream is damaged.');

        Filters::decode(new Stream(new Dictionary(['Filter' => new Name('FlateDecode')]), $compressed));
    }

    public function testAStreamNeverInflatesPastItsLimit(): void
    {
        self::assertSame(64 * 1024 * 1024, Filters::MAX_BYTES);
        self::assertSame(10_000, \strlen(Filters::decode($this->flate(str_repeat("\0", 10_000)), 10_000)));

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a compressed stream inflates past 10000 bytes.');

        Filters::decode($this->flate(str_repeat("\0", 10_001)), 10_000);
    }

    #[TestWith(['LZWDecode'])]
    #[TestWith(['ASCIIHexDecode'])]
    public function testAnotherFilterIsRefused(string $filter): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream it must read is encoded with a filter other than FlateDecode.');

        Filters::decode(new Stream(new Dictionary(['Filter' => new Name($filter)]), 'x'));
    }

    public function testAChainOfFiltersIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);

        Filters::decode(new Stream(new Dictionary(['Filter' => [new Name('FlateDecode'), new Name('FlateDecode')]]), 'x'));
    }

    public function testAFilterThatIsNoNameIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);

        Filters::decode(new Stream(new Dictionary(['Filter' => 'FlateDecode']), 'x'));
    }

    public function testPredictorOneChangesNothing(): void
    {
        self::assertSame("\x02abc", Filters::decode($this->flate("\x02abc", ['Predictor' => 1])));
        self::assertSame("\x02abc", Filters::decode($this->flate("\x02abc", [])));
    }

    public function testEachPngFilterIsUndone(): void
    {
        // Two columns of two colours: a pixel is two bytes, a row four.
        $parameters = ['Predictor' => 15, 'Columns' => 2, 'Colors' => 2, 'BitsPerComponent' => 8];
        $rows = [[10, 20, 30, 40], [11, 22, 33, 44], [200, 100, 50, 25], [1, 2, 3, 4], [9, 8, 250, 6]];
        $encoded = "\x00".$this->bytes($rows[0])
            ."\x01".$this->bytes([11, 22, 33 - 11, 44 - 22])
            ."\x02".$this->bytes([200 - 11, 100 - 22, 50 - 33, 25 - 44])
            ."\x03".$this->bytes([1 - 100, 2 - 50, 3 - intdiv(1 + 50, 2), 4 - intdiv(2 + 25, 2)])
            ."\x04".$this->bytes([9 - 1, 8 - 2, 250 - $this->paeth(9, 3, 1), 6 - $this->paeth(8, 4, 2)]);

        self::assertSame(implode('', array_map($this->bytes(...), $rows)), Filters::decode($this->flate($encoded, $parameters)));
    }

    /**
     * The second pixel of the second row has the left, up and corner given; the first pixel, whose only neighbour is
     * up, decodes to the left one.
     */
    #[TestWith([50, 60, 10, 60])] // estimate 100: up is the closest
    #[TestWith([10, 50, 50, 10])] // estimate 10: left is
    #[TestWith([10, 20, 15, 15])] // estimate 15: corner is
    #[TestWith([40, 10, 20, 40])] // estimate 30: left and corner as close, left wins
    #[TestWith([10, 40, 20, 40])] // estimate 30: up and corner as close, up wins
    public function testPaethPicksTheClosestNeighbour(int $left, int $up, int $corner, int $chosen): void
    {
        $encoded = "\x00".$this->bytes([$corner, $up])."\x04".$this->bytes([$left - $corner, 0]);

        self::assertSame($this->bytes([$corner, $up, $left, $chosen]), Filters::decode($this->flate($encoded, ['Predictor' => 12, 'Columns' => 2])));
    }

    public function testNoRowsDecodeToNothing(): void
    {
        self::assertSame('', Filters::decode($this->flate('', ['Predictor' => 12, 'Columns' => 3])));
    }

    /**
     * The last case declares rows of 8 GiB for two bytes of data: the row was allocated before the data was weighed.
     */
    #[TestWith(["\x00\x05", 3, 1, 8])]
    #[TestWith(["\x00\x05\x06\x07\x00\x05", 3, 1, 8])]
    #[TestWith(["\x00\x05\x06\x07\x00", 3, 1, 8])]
    #[TestWith(["\x00\x05\x06\x07\x00\x05\x06\x07\x08", 3, 1, 8])]
    #[TestWith(["\x00a", 4096, 4096, 4096])]
    public function testAnIncompleteRowIsRefused(string $rows, int $columns, int $colors, int $bits): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream ends with an incomplete row for its predictor.');

        Filters::decode($this->flate($rows, ['Predictor' => 12, 'Columns' => $columns, 'Colors' => $colors, 'BitsPerComponent' => $bits]));
    }

    public function testRowsOfFewerBitsAreRoundedUpToBytes(): void
    {
        // Nine 1-bit pixels: two bytes a row, the left neighbour one byte away.
        self::assertSame("\xF0\x0F\xF1\x1F", Filters::decode($this->flate("\x01\xF0\x1F\x02\x01\x10", ['Predictor' => 11, 'Columns' => 9, 'BitsPerComponent' => 1])));
    }

    #[TestWith([2])]
    #[TestWith([9])]
    #[TestWith([16])]
    #[TestWith(['12'])]
    public function testAPredictorOtherThanPngIsRefused(int|string $predictor): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream uses a predictor other than PNG.');

        Filters::decode($this->flate("\x00a", ['Predictor' => $predictor]));
    }

    #[TestWith([10])]
    #[TestWith([15])]
    public function testThePngPredictorsGoFrom10To15(int $predictor): void
    {
        self::assertSame('a', Filters::decode($this->flate("\x00a", ['Predictor' => $predictor])));
    }

    #[TestWith(['Columns', 0])]
    #[TestWith(['Columns', 4097])]
    #[TestWith(['Colors', 0])]
    #[TestWith(['BitsPerComponent', '8'])]
    public function testParametersOutOfRangeAreRefused(string $key, int|string $value): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream has predictor parameters out of range.');

        Filters::decode($this->flate("\x00a", ['Predictor' => 12, $key => $value]));
    }

    public function testParametersAtTheirBoundsAreRead(): void
    {
        self::assertSame(str_repeat('a', 4096), Filters::decode($this->flate("\x00".str_repeat('a', 4096), ['Predictor' => 12, 'Columns' => 4096])));
        self::assertSame('ab', Filters::decode($this->flate("\x00ab", ['Predictor' => 12, 'Columns' => 1, 'Colors' => 1, 'BitsPerComponent' => 16])));
    }

    public function testAnUnknownPngFilterIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream has a row of an unknown PNG filter.');

        Filters::decode($this->flate("\x05a", ['Predictor' => 12]));
    }

    /**
     * @param array<string, mixed>|null $parameters
     */
    private function flate(string $data, ?array $parameters = null): Stream
    {
        $dictionary = new Dictionary(['Filter' => new Name('FlateDecode')]);

        if (null !== $parameters) {
            $dictionary = $dictionary->with('DecodeParms', new Dictionary($parameters));
        }

        return new Stream($dictionary, (string) gzcompress($data));
    }

    /**
     * @param list<int> $values
     */
    private function bytes(array $values): string
    {
        return implode('', array_map(static fn (int $value): string => \chr($value & 0xFF), $values));
    }

    private function paeth(int $left, int $up, int $corner): int
    {
        $estimate = $left + $up - $corner;
        $distances = [abs($estimate - $left), abs($estimate - $up), abs($estimate - $corner)];

        if ($distances[0] <= $distances[1] && $distances[0] <= $distances[2]) {
            return $left;
        }

        return $distances[1] <= $distances[2] ? $up : $corner;
    }
}
