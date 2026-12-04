<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Source;

use Phil\ImportWizard\Exception\InvalidProfile;

/**
 * The bounds of a file read: its size, its rows after the header, the cells of a row and the cells of the whole file. A
 * file beyond them is refused whole, before any row is planned, so that the memory and the time an import takes stay
 * bounded: the text is kept once, up to its size, and a dry run keeps the cells of its rows, up to the cells of the file.
 */
final readonly class SourceLimits
{
    /** @var positive-int */
    public int $maxBytes;

    /** @var positive-int */
    public int $maxRows;

    /** @var positive-int */
    public int $maxColumns;

    /** @var positive-int */
    public int $maxCells;

    public function __construct(int $maxBytes = 8 * 1024 * 1024, int $maxRows = 20_000, int $maxColumns = 256, int $maxCells = 500_000)
    {
        if ($maxBytes < 1 || $maxRows < 1 || $maxColumns < 1 || $maxCells < 1) {
            throw InvalidProfile::because('The limits of a source must be positive.');
        }

        $this->maxBytes = $maxBytes;
        $this->maxRows = $maxRows;
        $this->maxColumns = $maxColumns;
        $this->maxCells = $maxCells;
    }
}
