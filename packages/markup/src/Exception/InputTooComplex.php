<?php

declare(strict_types=1);

namespace Phil\Markup\Exception;

use InvalidArgumentException;

/**
 * A source that fits in its ceiling of bytes but holds more of something than its reader parses, refused whole: a
 * source is never cut to fit. The budgets are the `maxLines` of `Reader\Markdown\MarkdownReader`,
 * `MarkdownReader::DEFAULT_MAX_LINES` unless configured, counted before the source is parsed, and the `maxTableCells`
 * of each reader of a format with tables, `Reader\MarkupReader::DEFAULT_MAX_TABLE_CELLS` unless configured, counted
 * while it is parsed, and the bytes the variables of a BBCode or wiki source expand to, every use counted, at most the
 * `maxBytes` of its reader; `$budget` says which one, `lines`, `cells` or `expansion`, and `$limit` its value.
 */
final class InputTooComplex extends InvalidArgumentException implements MarkupException
{
    public function __construct(
        string $message,
        public readonly string $budget,
        public readonly int $limit,
    ) {
        parent::__construct($message);
    }

    public static function lines(int $limit): self
    {
        return new self(\sprintf('The input holds more than %d lines.', $limit), 'lines', $limit);
    }

    public static function cells(int $limit): self
    {
        return new self(\sprintf('The tables of the input hold more than %d cells.', $limit), 'cells', $limit);
    }

    public static function expansion(int $limit): self
    {
        return new self(\sprintf('The variables of the input expand to more than %d bytes.', $limit), 'expansion', $limit);
    }
}
