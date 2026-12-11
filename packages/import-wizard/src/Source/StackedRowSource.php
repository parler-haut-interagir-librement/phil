<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Source;

use Generator;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Profile\HeaderName;

/**
 * Several files read as one, one after the other: their headers united — two headers that fold the same are one
 * column, whatever their order in each file —, then the headers of the cells each file gives its rows. Each row is
 * numbered anew, from line 2, and keeps the file and line it comes from in its origin.
 */
final readonly class StackedRowSource implements RowSource
{
    public const int MAX_FILES = 32;

    /** @var list<string> */
    private array $headers;

    /** @var array<int, array<int, int>> for each file, the position of each of its headers among the headers */
    private array $positions;

    /** @var array<int, array<int, string>> for each file, the cell each row receives, by position */
    private array $constants;

    /**
     * @param list<SourceFile> $files
     *
     * @throws SourceRefused when there is no file or more than 32, two files share a name, a file has a header that one
     *                       of its given cells names, or the headers are more than the limit
     */
    public function __construct(private array $files, SourceLimits $limits = new SourceLimits())
    {
        if ([] === $files || \count($files) > self::MAX_FILES) {
            throw SourceRefused::because('A stacked source reads 1 to 32 files.');
        }

        $headers = [];
        $folded = [];
        $positions = [];
        $constants = [];
        $names = [];

        foreach ($files as $index => $file) {
            if (\in_array($file->name, $names, true)) {
                throw SourceRefused::because(\sprintf('Two files are named "%s".', $file->name));
            }

            $names[] = $file->name;
            $own = [];

            foreach ($file->source->headers() as $position => $header) {
                $fold = HeaderName::fold($header);
                $at = '' === $fold ? null : ($folded[$fold] ?? null);

                if (null === $at) {
                    $at = \count($headers);
                    $headers[] = $header;
                    $folded[$fold] = $at;
                }

                $positions[$index][$position] = $at;
                $own[] = $fold;
            }

            foreach ($file->constants as $header => $cell) {
                $header = (string) $header;
                $fold = HeaderName::fold($header);

                if (\in_array($fold, $own, true)) {
                    throw SourceRefused::because(\sprintf('The file "%s" already has the column "%s".', $file->name, $header));
                }

                $at = $folded[$fold] ?? null;

                if (null === $at) {
                    $at = \count($headers);
                    $headers[] = $header;
                    $folded[$fold] = $at;
                }

                $constants[$index][$at] = $cell;
            }
        }

        if (\count($headers) > $limits->maxColumns) {
            throw SourceRefused::because(\sprintf('The files have more than %d columns together.', $limits->maxColumns));
        }

        $this->headers = $headers;
        $this->positions = $positions;
        $this->constants = $constants;
    }

    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * The rows of each file in turn, each cell under its united header; the cells past a file's header follow, so that
     * the plan still refuses them.
     *
     * @return Generator<int, SourceRow>
     */
    public function rows(): Generator
    {
        $line = 1;
        $width = \count($this->headers);

        foreach ($this->files as $index => $file) {
            $positions = $this->positions[$index] ?? [];
            $blank = array_fill(0, $width, '');

            foreach ($file->source->rows() as $row) {
                $cells = $blank;
                $extra = [];

                foreach ($row->cells as $position => $cell) {
                    if (isset($positions[$position])) {
                        $cells[$positions[$position]] = $cell;
                    } else {
                        $extra[] = $cell;
                    }
                }

                if (!$row->isBlank()) {
                    $cells = array_replace($cells, $this->constants[$index] ?? []);
                }

                yield new SourceRow(++$line, [...$cells, ...$extra], $row->malformed, new RowOrigin($row->origin->line ?? $row->line, $file->name, $row->origin?->group));
            }
        }
    }
}
