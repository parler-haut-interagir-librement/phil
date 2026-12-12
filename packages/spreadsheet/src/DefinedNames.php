<?php

declare(strict_types=1);

namespace Phil\Spreadsheet;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Override;
use Traversable;

/**
 * The names of a workbook, found as a spreadsheet finds them: from a sheet, its own name first, then the workbook's.
 *
 * @implements IteratorAggregate<int, DefinedName>
 */
final readonly class DefinedNames implements Countable, IteratorAggregate
{
    /**
     * @param list<DefinedName> $names in the order the workbook declares them
     */
    public function __construct(
        public array $names = [],
    ) {
    }

    /**
     * The name as seen from a sheet — the sheet's own name, else the workbook's — or from the workbook alone when no
     * sheet is given; names and sheets are compared without regard to case.
     */
    public function find(string $name, ?string $sheet = null): ?DefinedName
    {
        $name = mb_strtolower($name, 'UTF-8');
        $sheet = null === $sheet ? null : mb_strtolower($sheet, 'UTF-8');
        $global = null;

        foreach ($this->names as $defined) {
            if (mb_strtolower($defined->name, 'UTF-8') !== $name) {
                continue;
            }

            if (null === $defined->sheet) {
                $global ??= $defined;
            } elseif (null !== $sheet && mb_strtolower($defined->sheet, 'UTF-8') === $sheet) {
                return $defined;
            }
        }

        return $global;
    }

    #[Override]
    public function count(): int
    {
        return \count($this->names);
    }

    #[Override]
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->names);
    }
}
