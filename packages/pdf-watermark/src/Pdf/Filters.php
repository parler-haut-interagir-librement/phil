<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Pdf;

use Phil\PdfWatermark\Exception\UnreadablePdf;

/**
 * Decodes the streams the watermarker reads, cross-reference streams and object streams: no filter, or `FlateDecode`
 * with or without a PNG predictor, as PDF writers make them. A stream never inflates past 64 MiB.
 *
 * @internal
 */
final class Filters
{
    public const int MAX_BYTES = 64 * 1024 * 1024;

    private const int CHUNK = 4096;

    private function __construct()
    {
    }

    /**
     * @param int $maxBytes the most bytes the stream may inflate to
     */
    public static function decode(Stream $stream, int $maxBytes = self::MAX_BYTES): string
    {
        $filter = $stream->dictionary->get('Filter');
        $parameters = $stream->dictionary->get('DecodeParms');

        if (\is_array($filter) && 1 === \count($filter)) {
            $filter = $filter[0];
            $parameters = \is_array($parameters) ? ($parameters[0] ?? null) : $parameters;
        }

        if (null === $filter || [] === $filter) {
            return $stream->data;
        }

        if (!$filter instanceof Name || 'FlateDecode' !== $filter->value) {
            throw UnreadablePdf::because('a stream it must read is encoded with a filter other than FlateDecode.');
        }

        $data = self::inflate($stream->data, $maxBytes);

        return $parameters instanceof Dictionary ? self::unpredict($data, $parameters) : $data;
    }

    private static function inflate(string $data, int $maxBytes): string
    {
        $context = inflate_init(\ZLIB_ENCODING_DEFLATE);

        if (false === $context) {
            throw UnreadablePdf::because('zlib cannot inflate.');
        }

        $inflated = '';
        set_error_handler(static fn (): bool => true);

        try {
            foreach (str_split($data, self::CHUNK) as $chunk) {
                $part = inflate_add($context, $chunk, \ZLIB_SYNC_FLUSH);

                if (false === $part) {
                    throw UnreadablePdf::because('a compressed stream is damaged.');
                }

                $inflated .= $part;

                if (\strlen($inflated) > $maxBytes) {
                    throw UnreadablePdf::because(\sprintf('a compressed stream inflates past %d bytes.', $maxBytes));
                }
            }
        } finally {
            restore_error_handler();
        }

        return $inflated;
    }

    private static function unpredict(string $data, Dictionary $parameters): string
    {
        $predictor = $parameters->get('Predictor') ?? 1;

        if (1 === $predictor || '' === $data) {
            return $data;
        }

        if (!\is_int($predictor) || $predictor < 10 || $predictor > 15) {
            throw UnreadablePdf::because('a stream uses a predictor other than PNG.');
        }

        $columns = self::positive($parameters->get('Columns') ?? 1);
        $colors = self::positive($parameters->get('Colors') ?? 1);
        $bits = self::positive($parameters->get('BitsPerComponent') ?? 8);
        $pixel = max(1, intdiv($colors * $bits, 8));
        $width = intdiv($colors * $bits * $columns + 7, 8);

        // Whole rows only: a row then costs its own bytes, so the decoded bytes stay under the inflated ones whatever
        // width the parameters declare, and no row is padded out to a width the data never had.
        if (0 !== \strlen($data) % ($width + 1)) {
            throw UnreadablePdf::because('a stream ends with an incomplete row for its predictor.');
        }

        $previous = str_repeat("\0", $width);
        $decoded = '';

        foreach (str_split($data, $width + 1) as $row) {
            $type = \ord($row[0]);
            $row = substr($row, 1);
            $line = '';

            for ($i = 0; $i < $width; ++$i) {
                // Before the first pixel, left and corner are both 0.
                $left = $i >= $pixel ? \ord($line[$i - $pixel]) : 0;
                $up = \ord($previous[$i]);
                $corner = $i >= $pixel ? \ord($previous[$i - $pixel]) : $left;
                $line .= \chr((\ord($row[$i]) + match ($type) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => self::paeth($left, $up, $corner),
                    default => throw UnreadablePdf::because('a stream has a row of an unknown PNG filter.'),
                }) & 0xFF);
            }

            $decoded .= $line;
            $previous = $line;
        }

        return $decoded;
    }

    private static function paeth(int $left, int $up, int $corner): int
    {
        $estimate = $left + $up - $corner;
        $toLeft = abs($estimate - $left);
        $toUp = abs($estimate - $up);
        $toCorner = abs($estimate - $corner);

        if ($toLeft <= $toUp && $toLeft <= $toCorner) {
            return $left;
        }

        return $toUp <= $toCorner ? $up : $corner;
    }

    /**
     * @return int<1, 4096>
     */
    private static function positive(mixed $value): int
    {
        if (!\is_int($value) || $value < 1 || $value > 4096) {
            throw UnreadablePdf::because('a stream has predictor parameters out of range.');
        }

        return $value;
    }
}
