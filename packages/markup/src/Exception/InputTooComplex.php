<?php

declare(strict_types=1);

namespace Phil\Markup\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A source that fits in its ceiling of bytes but holds more of something than its reader parses, refused whole: a
 * source is never cut to fit. The budgets are the `maxLines` of `Reader\Markdown\MarkdownReader`,
 * `MarkdownReader::DEFAULT_MAX_LINES` unless configured, counted before the source is parsed, and the `maxTableCells`
 * of each reader of a format with tables, `Reader\MarkupReader::DEFAULT_MAX_TABLE_CELLS` unless configured, counted
 * while it is parsed, and the bytes the variables of a BBCode or wiki source expand to, every use counted, at most the
 * `maxBytes` of its reader; the `maxNodes` of the readers of Markdown and BBCode, `MarkupReader::DEFAULT_MAX_NODES`
 * unless configured, counted while the source is parsed; and the limits of `phil/ujo` on the document the source makes —
 * its blocks, their depth, the length of a text, the tags in it. `$budget` says which one, `lines`, `cells`,
 * `expansion`, `nodes` or `document`, and `$limit` its value.
 */
final class InputTooComplex extends InvalidArgumentException implements MarkupException
{
    public function __construct(
        string $message,
        public readonly string $budget,
        public readonly int $limit,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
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

    public static function nodes(int $limit): self
    {
        return new self(\sprintf('The input holds more than %d tags, blocks and inline elements.', $limit), 'nodes', $limit);
    }

    /**
     * @param Throwable $previous the refusal of `phil/ujo`, which says where in the document
     */
    public static function document(int $limit, Throwable $previous): self
    {
        return new self(\sprintf('The input makes a document past one of its limits, %d.', $limit), 'document', $limit, $previous);
    }
}
