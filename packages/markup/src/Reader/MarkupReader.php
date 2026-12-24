<?php

declare(strict_types=1);

namespace Phil\Markup\Reader;

use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Exception\InputTooLarge;
use Phil\Markup\Exception\InvalidSource;

/**
 * Reads a source in one format into a UJO document, checked and in canonical form: the step every format takes
 * before it is rendered as HTML by `phil/ujo`.
 *
 * Each reader of the library refuses a source longer than its `maxBytes`, before it parses it; the Markdown reader also
 * refuses one holding more lines than its `maxLines`. Each reader of a written format, and the HTML reader, refuses a
 * source whose tables hold more cells than its `maxTableCells`, the empty ones added to even out their rows included.
 * Each reader of BBCode or of a wiki refuses a source whose variables, every use counted, write more than its
 * `maxBytes`. The Markdown and BBCode readers refuse a source that is parsed into more nodes than their `maxNodes`; every
 * reader, a source whose document passes a limit of `phil/ujo`.
 */
interface MarkupReader
{
    /**
     * The ceiling of a source, in bytes, of each reader and of `Adapter\DefaultCompiler` unless configured: 1 MiB.
     * `UjoReader` has its own, 4 MiB.
     */
    public const int DEFAULT_MAX_BYTES = 1_048_576;

    /**
     * The most cells the tables of one source hold by default, together, the empty cells added to even out their rows
     * included, as cmark-gfm bounds the cells it adds: 16,384. A cell takes one to two kilobytes of memory once read,
     * whatever the few bytes that wrote it, so that a source of a megabyte full of cells would take hundreds of
     * megabytes; 16,384 cells take under 40 MB in rows of several, 65 MB each in its own row.
     */
    public const int DEFAULT_MAX_TABLE_CELLS = 16_384;

    /**
     * The most nodes one source of Markdown or BBCode is parsed into by default, together: tags but those of the rows and
     * cells of tables, which have their own budget, blocks, items of lists and inline elements, delimiters included. A
     * node takes up to three kilobytes of memory whatever the few bytes that wrote it, `[*]` or `- `: a megabyte of them
     * would take hundreds of megabytes, and 32,768 take under 90 MB.
     */
    public const int DEFAULT_MAX_NODES = 32_768;

    /**
     * @throws InputTooLarge   when the source is longer than the reader's ceiling
     * @throws InputTooComplex when the source holds more than a budget of the reader allows, such as its lines or the cells
     *                         of its tables
     * @throws InvalidSource   when the format has rules a source can break; the readers of written formats never throw it
     */
    public function read(string $source): Reading;
}
