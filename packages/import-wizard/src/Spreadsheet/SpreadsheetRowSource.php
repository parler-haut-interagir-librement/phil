<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Spreadsheet;

use DateTimeImmutable;
use Generator;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Source\SourceLimits;
use Phil\ImportWizard\Source\SourceRow;
use Phil\Spreadsheet\Cell;
use Phil\Spreadsheet\CellType;
use Phil\Spreadsheet\Contract\SpreadsheetReader;
use Phil\Spreadsheet\Exception\SpreadsheetException;
use Phil\Spreadsheet\Row;
use Phil\Spreadsheet\Xlsx\XlsxReader;

/**
 * The rows of a sheet read by phil/spreadsheet — XLSX, ODS —, as text: a whole number as its digits, a date as
 * `YYYY-MM-DD`, a date and time as `YYYY-MM-DD HH:MM:SS`, yes or no as `1` or `0`; the line of each row is its number
 * in the sheet. The sheet is read whole once when the source is made, to refuse it before any row is planned, then again
 * by `rows()`, one row at a time: the file must not change in between. The reader's own limits bound the archive.
 */
final readonly class SpreadsheetRowSource implements RowSource
{
    /** @var list<string> */
    private array $headers;

    private int $headerNumber;

    /**
     * @throws SourceRefused when the file cannot be read, has no header, or goes past the limits
     */
    public function __construct(
        private SpreadsheetReader $reader,
        private string $path,
        private ?string $sheet = null,
        SourceLimits $limits = new SourceLimits(),
    ) {
        if (is_file($path) && filesize($path) > $limits->maxBytes) {
            throw SourceRefused::because(\sprintf('The file is larger than %d bytes.', $limits->maxBytes));
        }

        $header = null;
        $rows = 0;
        $cells = 0;

        foreach ($this->read() as $row) {
            $width = \count($row->cells);
            $cells += $width;

            if (null !== $header) {
                ++$rows;
            } elseif (!$this->isBlank($row)) {
                $header = $row;
            }

            if ($width > $limits->maxColumns || $rows > $limits->maxRows || $cells > $limits->maxCells) {
                throw SourceRefused::because(\sprintf('The sheet has more than %d rows, %d columns or %d cells.', $limits->maxRows, $limits->maxColumns, $limits->maxCells));
            }
        }

        if (null === $header) {
            throw SourceRefused::because('The sheet has no header.');
        }

        $this->headers = array_map(trim(...), $this->texts($header));
        $this->headerNumber = $header->number;
    }

    /**
     * The first sheet of an XLSX file, or the sheet named.
     */
    public static function xlsx(string $path, ?string $sheet = null, SourceLimits $limits = new SourceLimits()): self
    {
        return new self(new XlsxReader(), $path, $sheet, $limits);
    }

    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * @return Generator<int, SourceRow>
     */
    public function rows(): Generator
    {
        foreach ($this->read() as $row) {
            if ($row->number > $this->headerNumber) {
                yield new SourceRow($row->number, $this->texts($row));
            }
        }
    }

    /**
     * @return Generator<int, Row>
     */
    private function read(): Generator
    {
        try {
            yield from $this->reader->rows($this->path, $this->sheet);
        } catch (SpreadsheetException $spreadsheetException) {
            throw SourceRefused::because($spreadsheetException->getMessage());
        }
    }

    /**
     * @return list<string>
     */
    private function texts(Row $row): array
    {
        return array_map($this->text(...), $row->cells);
    }

    private function text(Cell $cell): string
    {
        $value = $cell->value;

        return match (true) {
            $value instanceof DateTimeImmutable => $value->format(CellType::Date === $cell->type ? 'Y-m-d' : 'Y-m-d H:i:s'),
            \is_bool($value) => $value ? '1' : '0',
            default => (string) $value,
        };
    }

    private function isBlank(Row $row): bool
    {
        return array_all($this->texts($row), static fn (string $cell): bool => '' === trim($cell));
    }
}
