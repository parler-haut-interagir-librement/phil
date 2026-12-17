<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Xlsx;

use Generator;
use Override;
use Phil\Spreadsheet\CellRange;
use Phil\Spreadsheet\CellType;
use Phil\Spreadsheet\Contract\SpreadsheetReader;
use Phil\Spreadsheet\DefinedName;
use Phil\Spreadsheet\DefinedNames;
use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\Format;
use Phil\Spreadsheet\Internal\Archive;
use Phil\Spreadsheet\Internal\ByteBudget;
use Phil\Spreadsheet\Internal\SafeXmlReader;
use Phil\Spreadsheet\ReadLimits;
use XMLReader;

/**
 * Reads the rows of an Office Open XML (XLSX) workbook, transitional or strict, one row at a time: the worksheet is
 * read node by node from the archive, never extracted, so memory stays that of one row and of the shared texts, which
 * the limits bound.
 *
 * A text is a text, a number a number, a boolean a boolean; a number under a date format is a date, or a date and time
 * when the format shows a time, in UTC to the millisecond, and a time of day under a format that shows no day. A
 * formula gives the value saved with it. An error such as `#DIV/0!` is read as its text.
 *
 * Besides the rows, it reads the merged cells of a sheet and the names of the workbook, with the sheet each belongs to.
 */
final readonly class XlsxReader implements SpreadsheetReader
{
    private const string OFFICE_DOCUMENT = 'officeDocument';

    /** What a PHP string, or an entry of an array, takes besides its bytes. */
    private const int ENTRY_BYTES = 32;

    public function __construct(
        private ReadLimits $limits = new ReadLimits(),
    ) {
    }

    #[Override]
    public function format(): Format
    {
        return Format::Xlsx;
    }

    #[Override]
    public function sheetNames(string $path): array
    {
        $archive = Archive::open($path, $this->limits);

        try {
            return array_keys($this->workbook($archive, false)['sheets']);
        } finally {
            $archive->close();
        }
    }

    #[Override]
    public function rows(string $path, ?string $sheet = null): Generator
    {
        $archive = Archive::open($path, $this->limits);

        try {
            $workbook = $this->workbook($archive, false);
            $part = $this->sheetPart($workbook['sheets'], $sheet);
            $parser = new XlsxSheetParser(
                null === $workbook['sharedStrings'] ? [] : $this->sharedStrings($archive, $workbook['sharedStrings']),
                null === $workbook['styles'] ? [] : $this->dateStyles($archive, $workbook['styles']),
                $workbook['date1904'],
                $this->limits,
                $part,
            );
            $reader = $archive->xml($part);

            try {
                yield from $parser->rows($reader);
            } finally {
                $reader->close();
            }
        } finally {
            $archive->close();
        }
    }

    /**
     * The blocks of merged cells of a sheet, in the order the sheet lists them. Their value is that of their top left
     * cell, which `rows()` gives; the other cells of a block are empty.
     *
     * @param string|null $sheet the sheet's name, the first sheet when null
     *
     * @return list<CellRange>
     *
     * @throws ReadRefused when the file cannot be read, goes over a limit, is unsafe, or has no such sheet
     */
    public function mergedCells(string $path, ?string $sheet = null): array
    {
        $archive = Archive::open($path, $this->limits);

        try {
            $part = $this->sheetPart($this->workbook($archive, false)['sheets'], $sheet);
            $reader = $archive->xml($part);
            $blocks = [];
            $most = min($this->limits->maxCells, $this->limits->maxMergedBlocks);

            try {
                while ($reader->read()) {
                    if (XMLReader::ELEMENT !== $reader->xml->nodeType || 'mergeCell' !== $reader->xml->localName) {
                        continue;
                    }

                    if (\count($blocks) >= $most) {
                        throw ReadRefused::overLimit('The number of merged blocks', $most);
                    }

                    $blocks[] = CellRange::fromReference((string) $reader->attribute('ref')) ?? throw ReadRefused::malformed($part, 'merges cells it does not name');
                }
            } finally {
                $reader->close();
            }

            return $blocks;
        } finally {
            $archive->close();
        }
    }

    /**
     * The names of the workbook, in the order it declares them, each with the sheet it belongs to.
     *
     * @throws ReadRefused when the file cannot be read, goes over a limit, or is unsafe
     */
    public function definedNames(string $path): DefinedNames
    {
        $archive = Archive::open($path, $this->limits);

        try {
            return new DefinedNames($this->workbook($archive, true)['names']);
        } finally {
            $archive->close();
        }
    }

    /**
     * @throws ReadRefused when the metadata of the workbook would go over `maxMetadataBytes`
     */
    private function keep(ByteBudget $memory, int $bytes): void
    {
        if (!$memory->spend($bytes + self::ENTRY_BYTES)) {
            throw $this->metadataOverLimit();
        }
    }

    private function metadataOverLimit(): ReadRefused
    {
        return ReadRefused::overLimit('The memory of the sheets, relationships and names of the workbook', $this->limits->maxMetadataBytes);
    }

    /**
     * @param array<string, string> $sheets
     *
     * @throws ReadRefused when there is no such sheet
     */
    private function sheetPart(array $sheets, ?string $sheet): string
    {
        $part = null === $sheet ? reset($sheets) : ($sheets[$sheet] ?? null);

        if (null === $part || false === $part) {
            throw ReadRefused::because(\sprintf('The workbook has no sheet "%s".', mb_scrub(mb_substr((string) $sheet, 0, 100), 'UTF-8')));
        }

        return $part;
    }

    /**
     * The workbook's sheets — their part by their name, in order —, its names when they are asked for, its shared
     * texts, its styles and its date system. What is kept of them is weighed against `maxMetadataBytes` before it is.
     *
     * @return array{sheets: array<string, string>, names: list<DefinedName>, sharedStrings: string|null, styles: string|null, date1904: bool}
     */
    private function workbook(Archive $archive, bool $withNames): array
    {
        $memory = new ByteBudget($this->limits->maxMetadataBytes);
        $main = 'xl/workbook.xml';

        if ($archive->has('_rels/.rels')) {
            foreach ($this->relationships($archive, '_rels/.rels', '', $memory, [self::OFFICE_DOCUMENT], []) as [$type, $target]) {
                if (self::OFFICE_DOCUMENT === $type) {
                    $main = $target;

                    break;
                }
            }
        }

        [$declared, $names, $date1904] = $this->workbookPart($archive, $main, $withNames, $memory);
        $folder = \dirname($main);
        $folder = '.' === $folder ? '' : $folder;

        $relationships = $this->relationships($archive, ('' === $folder ? '' : $folder.'/').'_rels/'.basename($main).'.rels', $folder, $memory, ['worksheet', 'sharedStrings', 'styles'], array_column($declared, 1));
        $sheets = [];
        $sharedStrings = null;
        $styles = null;

        foreach ($declared as [$name, $id]) {
            [$type, $target] = $relationships[$id] ?? throw ReadRefused::malformed($main, \sprintf('names the sheet "%s" without its part', mb_scrub(mb_substr($name, 0, 100), 'UTF-8')));

            if ('worksheet' === $type) {
                $sheets[$name] = $target;
            }
        }

        foreach ($relationships as [$type, $target]) {
            if ('sharedStrings' === $type) {
                $sharedStrings = $target;
            } elseif ('styles' === $type) {
                $styles = $target;
            }
        }

        return ['sheets' => $sheets, 'names' => $this->names($names, array_column($declared, 0), $main), 'sharedStrings' => $sharedStrings, 'styles' => $styles, 'date1904' => $date1904];
    }

    /**
     * The sheets the workbook part declares, its names when they are asked for, and its date system.
     *
     * @return array{list<array{string, string}>, list<array{string, string, string|null, bool}>, bool}
     */
    private function workbookPart(Archive $archive, string $main, bool $withNames, ByteBudget $memory): array
    {
        $reader = $archive->xml($main);
        $declared = [];
        $names = [];
        $date1904 = false;

        try {
            while ($reader->read()) {
                if (XMLReader::ELEMENT !== $reader->xml->nodeType) {
                    continue;
                }

                if ('workbookPr' === $reader->xml->localName) {
                    $date1904 = \in_array($reader->attribute('date1904'), ['1', 'true'], true);
                } elseif ('sheet' === $reader->xml->localName) {
                    // Each sheet of a workbook is a part of its archive, or names one.
                    if (\count($declared) >= $this->limits->maxEntries) {
                        throw ReadRefused::overLimit('The number of sheets', $this->limits->maxEntries);
                    }

                    $sheet = [(string) $reader->attribute('name'), (string) $reader->attribute('id')];
                    $this->keep($memory, \strlen($sheet[0]) + \strlen($sheet[1]));
                    $declared[] = $sheet;
                } elseif ($withNames && 'definedName' === $reader->xml->localName) {
                    if (\count($names) >= $this->limits->maxDefinedNames) {
                        throw ReadRefused::overLimit('The number of defined names', $this->limits->maxDefinedNames);
                    }

                    $names[] = $this->definedName($reader, $main, $memory);
                }
            }
        } finally {
            $reader->close();
        }

        return [$declared, $names, $date1904];
    }

    /**
     * A name of the workbook, its reference weighed as it is read.
     *
     * @return array{string, string, string|null, bool} name, reference, position of its sheet, hidden
     */
    private function definedName(SafeXmlReader $reader, string $main, ByteBudget $memory): array
    {
        $name = $reader->attribute('name') ?? throw ReadRefused::malformed($main, 'has a defined name without its name');
        $position = $reader->attribute('localSheetId');
        $hidden = \in_array($reader->attribute('hidden'), ['1', 'true'], true);
        $this->keep($memory, \strlen($name) + \strlen((string) $position));
        $reference = $reader->text($memory->remaining) ?? throw $this->metadataOverLimit();
        $this->keep($memory, \strlen($reference));

        return [$name, $reference, $position, $hidden];
    }

    /**
     * The names of the workbook, each with the sheet it belongs to: a name of one sheet gives the sheet's position among
     * all the sheets declared, charts included.
     *
     * @param list<array{string, string, string|null, bool}> $names  name, reference, position of its sheet, hidden
     * @param list<string>                                   $sheets the names of the sheets declared, in order
     *
     * @return list<DefinedName>
     */
    private function names(array $names, array $sheets, string $main): array
    {
        $defined = [];

        foreach ($names as [$name, $reference, $position, $hidden]) {
            $owner = null;

            if (null !== $position) {
                $owner = 1 === preg_match('/^\d{1,5}$/D', $position) ? ($sheets[(int) $position] ?? null) : null;

                if (null === $owner) {
                    throw ReadRefused::malformed($main, \sprintf('gives the name "%s" to a sheet it does not have', mb_scrub(mb_substr($name, 0, 100), 'UTF-8')));
                }
            }

            $defined[] = new DefinedName($name, $reference, $owner, $hidden);
        }

        return $defined;
    }

    /**
     * The relationships of a part that are needed: the last segment of their type and their target inside the archive,
     * by identifier. A target outside the archive is skipped; one above its root is refused.
     *
     * @param list<string> $types the types kept
     * @param list<string> $ids   the identifiers kept, whatever their type
     *
     * @return array<string, array{string, string}>
     */
    private function relationships(Archive $archive, string $part, string $folder, ByteBudget $memory, array $types, array $ids): array
    {
        if (!$archive->has($part)) {
            return [];
        }

        $reader = $archive->xml($part);
        $relationships = [];
        $kept = array_flip($types);
        $ids = array_flip($ids);

        try {
            while ($reader->read()) {
                if (XMLReader::ELEMENT !== $reader->xml->nodeType || 'Relationship' !== $reader->xml->localName || 'External' === $reader->attribute('TargetMode')) {
                    continue;
                }

                $type = (string) $reader->attribute('Type');
                $slash = strrpos($type, '/');
                $type = false === $slash ? $type : substr($type, $slash + 1);
                $id = (string) $reader->attribute('Id');

                if (!isset($kept[$type]) && !isset($ids[$id])) {
                    continue;
                }

                // Each relationship kept names a part of the archive.
                if (\count($relationships) >= $this->limits->maxEntries) {
                    throw ReadRefused::overLimit(\sprintf('The number of relationships of the part "%s"', $part), $this->limits->maxEntries);
                }

                $target = Archive::resolve($folder, (string) $reader->attribute('Target'));
                $this->keep($memory, \strlen($id) + \strlen($type) + \strlen($target));
                $relationships[$id] = [$type, $target];
            }
        } finally {
            $reader->close();
        }

        return $relationships;
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(Archive $archive, string $part): array
    {
        $reader = $archive->xml($part);
        $xml = $reader->xml;
        $strings = [];
        $current = null;
        $phonetic = 0;
        $bytes = 0;

        try {
            while ($reader->read()) {
                $name = $xml->localName;

                if (XMLReader::ELEMENT === $xml->nodeType) {
                    if ('si' === $name) {
                        $current = '';
                    } elseif ('rPh' === $name && !$xml->isEmptyElement) {
                        ++$phonetic;
                    } elseif ('t' === $name && null !== $current && 0 === $phonetic) {
                        // A fragment is weighed against what the shared texts have left before it is kept.
                        $current .= $reader->text($this->limits->maxSharedStringsBytes - $bytes - \strlen($current)) ?? throw ReadRefused::overLimit('The memory of the shared texts', $this->limits->maxSharedStringsBytes);
                    }
                }

                if ('rPh' === $name && XMLReader::END_ELEMENT === $xml->nodeType) {
                    --$phonetic;
                } elseif ('si' === $name && null !== $current && (XMLReader::END_ELEMENT === $xml->nodeType || $xml->isEmptyElement)) {
                    // A text costs its bytes and the memory of a PHP string besides.
                    $bytes += \strlen($current) + 32;

                    if ($bytes > $this->limits->maxSharedStringsBytes) {
                        throw ReadRefused::overLimit('The memory of the shared texts', $this->limits->maxSharedStringsBytes);
                    }

                    $strings[] = XlsxText::unescape($current);
                    $current = null;
                }
            }
        } finally {
            $reader->close();
        }

        return $strings;
    }

    /**
     * @return array<int, CellType>
     */
    private function dateStyles(Archive $archive, string $part): array
    {
        $reader = $archive->xml($part);

        try {
            return new XlsxStyles($this->limits, $part)->dateStyles($reader);
        } finally {
            $reader->close();
        }
    }
}
