<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Format;

use Override;
use Phil\ReportingBundle\Application\Contract\ReportFormat;
use Phil\ReportingBundle\Application\Report\ReportStream;

/**
 * A JSON array with one object per row, keyed by the columns' headings, written as the rows come.
 *
 * The rows are gathered in a buffer handed to the stream once it holds 8 KiB: one write per row would cost a system
 * call per row on a file, the output or a response body, while the memory stays bounded by the buffer and one row.
 */
final readonly class JsonFormat implements ReportFormat
{
    private const int FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

    /**
     * The bytes gathered before they are handed to the stream.
     */
    private const int BUFFER = 8_192;

    #[Override]
    public static function key(): string
    {
        return 'json';
    }

    #[Override]
    public function mediaType(): string
    {
        return 'application/json';
    }

    #[Override]
    public function extension(): string
    {
        return 'json';
    }

    #[Override]
    public function write(ReportStream $stream, array $columns, iterable $rows): void
    {
        $buffer = '';
        $separator = "[\n";

        foreach ($rows as $row) {
            $buffer .= $separator.json_encode((object) array_combine($columns, $row), self::FLAGS);
            $separator = ",\n";

            if (\strlen($buffer) >= self::BUFFER) {
                $stream->write($buffer);
                $buffer = '';
            }
        }

        $stream->write($buffer.("[\n" === $separator ? "[]\n" : "\n]\n"));
    }
}
