<?php

declare(strict_types=1);

namespace Phil\Spreadsheet;

/**
 * A name a workbook gives to cells, such as `Adresse` for `Livraison!$B$6`: a template is filled by its names rather
 * than by coordinates that move from one version to the next.
 *
 * A name belongs to the whole workbook, or to one sheet only: two sheets may each have their own `Adresse`.
 */
final readonly class DefinedName
{
    /**
     * @param string      $name      the name, which a spreadsheet compares without regard to case
     * @param string      $reference what the name refers to, as the workbook writes it: `Livraison!$B$6`, a range, a
     *                               formula or `#REF!`
     * @param string|null $sheet     the sheet the name belongs to, null for a name of the whole workbook
     * @param bool        $hidden    whether the spreadsheet hides the name from its list, as it does with its own
     */
    public function __construct(
        public string $name,
        public string $reference,
        public ?string $sheet = null,
        public bool $hidden = false,
    ) {
    }

    /**
     * The sheet of the cells the name refers to, which need not be the sheet it belongs to; null when the reference is
     * not a sheet and a range.
     */
    public function referencedSheet(): ?string
    {
        return $this->target()[0] ?? null;
    }

    /**
     * The cells the name refers to; null when the reference is not a sheet and a range — a formula, several ranges,
     * a whole row or a deleted sheet.
     */
    public function range(): ?CellRange
    {
        return $this->target()[1] ?? null;
    }

    /**
     * @return array{string, CellRange}|null
     */
    private function target(): ?array
    {
        // A sheet name is quoted, its own apostrophes doubled, unless it is a plain word; `#REF!` and `[1]` of another
        // workbook are no sheet. The range is checked by `CellRange`, a line break at its end included.
        if (1 !== preg_match('/^(?:\'((?:[^\']|\'\')+)\'|([^\'!:\s(),;=<>&"+*\/^#\[\]-][^\'!:\s(),;=<>&"+*\/^#\[\]]*))!([^!]+)$/', $this->reference, $match, \PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        $range = CellRange::fromReference($match[3]);

        return $range instanceof CellRange ? [$match[2] ?? str_replace("''", "'", (string) $match[1]), $range] : null;
    }
}
