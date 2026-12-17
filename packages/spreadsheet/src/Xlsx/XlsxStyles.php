<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Xlsx;

use Phil\Spreadsheet\CellType;
use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\Internal\SafeXmlReader;
use Phil\Spreadsheet\ReadLimits;
use XMLReader;

/**
 * Reads the styles part of an XLSX workbook for the kind of date of each cell style: the number formats and the cell
 * formats together are bounded by `maxStyles`, and each format is classified once, when it is declared or first used.
 *
 * One instance reads one part.
 *
 * @internal
 */
final class XlsxStyles
{
    /** Excel writes a number format of 255 characters at most, which is 1,020 bytes of UTF-8 at most. */
    private const int MAX_FORMAT_CODE_BYTES = 1_024;

    /** @var array<int, CellType|null> the kind of each format met, by its identifier */
    private array $formats = [];

    /** @var array<int, CellType> */
    private array $kinds = [];

    private int $cellFormats = 0;

    private int $count = 0;

    public function __construct(
        private readonly ReadLimits $limits,
        private readonly string $part,
    ) {
    }

    /**
     * The kind of date of each cell style whose number format shows one, by the style's index.
     *
     * @return array<int, CellType>
     *
     * @throws ReadRefused when the part is unsafe, malformed or over a limit
     */
    public function dateStyles(SafeXmlReader $reader): array
    {
        $xml = $reader->xml;
        $inCellFormats = false;

        while ($reader->read()) {
            if (XMLReader::END_ELEMENT === $xml->nodeType && 'cellXfs' === $xml->localName) {
                $inCellFormats = false;
            }

            if (XMLReader::ELEMENT !== $xml->nodeType) {
                continue;
            }

            $name = $xml->localName;

            if ('cellXfs' === $name) {
                $inCellFormats = !$xml->isEmptyElement;
            } elseif ('numFmt' === $name) {
                $this->numberFormat($xml);
            } elseif ($inCellFormats && 'xf' === $name) {
                $this->cellFormat($xml);
            }
        }

        return $this->kinds;
    }

    private function numberFormat(XMLReader $xml): void
    {
        $this->count();
        $id = (int) $xml->getAttribute('numFmtId');
        $code = (string) $xml->getAttribute('formatCode');

        if (\strlen($code) > self::MAX_FORMAT_CODE_BYTES) {
            throw ReadRefused::malformed($this->part, \sprintf('has a number format longer than %d bytes', self::MAX_FORMAT_CODE_BYTES));
        }

        $this->formats[$id] = NumberFormats::kind($id, $code);
    }

    private function cellFormat(XMLReader $xml): void
    {
        $this->count();
        $id = (int) $xml->getAttribute('numFmtId');

        if (!\array_key_exists($id, $this->formats)) {
            $this->formats[$id] = NumberFormats::kind($id, null);
        }

        $kind = $this->formats[$id];

        if ($kind instanceof CellType) {
            $this->kinds[$this->cellFormats] = $kind;
        }

        ++$this->cellFormats;
    }

    /**
     * @throws ReadRefused when the formats and styles go over `maxStyles`
     */
    private function count(): void
    {
        if (++$this->count > $this->limits->maxStyles) {
            throw ReadRefused::overLimit('The number of number formats and cell styles', $this->limits->maxStyles);
        }
    }
}
