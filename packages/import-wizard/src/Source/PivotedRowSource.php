<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Source;

use Generator;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Profile\HeaderName;
use Phil\ImportWizard\Profile\Pivot;

/**
 * The rows of a source with a column per group and field, read as a row per group: the headers that are not pivoted,
 * then the pivot's header, then its fields. A group whose cells are all blank in a row gives no row. Each row is
 * numbered anew, from line 2, and keeps the line it comes from and its group in its origin. A source with no pivoted
 * header but the pivot's header or a field — a file of rejected rows, already one row per group — is read as it is.
 */
final readonly class PivotedRowSource implements RowSource
{
    /** @var list<string> */
    private array $headers;

    /** @var list<int> the positions of the headers that are not pivoted */
    private array $kept;

    /** @var array<int, array{string, array<int, int>}> each group as first written, with the position of each of its fields */
    private array $groups;

    private int $fieldCount;

    /**
     * @throws SourceRefused when no header is a group and a field of the pivot, the pivot's header or a field; or when a
     *                       header that is not pivoted reads as the pivot's header or a field beside pivoted ones
     */
    public function __construct(private RowSource $source, Pivot $pivot)
    {
        $folds = array_map(HeaderName::fold(...), $pivot->fields);
        $fields = array_flip($folds);
        $reserved = [HeaderName::fold($pivot->header), ...$folds];
        $kept = [];
        $headers = [];
        $groups = [];
        $indexes = [];
        $clash = null;

        foreach ($source->headers() as $position => $header) {
            $at = strrpos($header, $pivot->separator);
            $group = false === $at ? '' : trim(substr($header, 0, $at));
            $field = false === $at ? null : ($fields[HeaderName::fold(substr($header, $at + \strlen($pivot->separator)))] ?? null);
            $fold = HeaderName::fold($group);

            if (null !== $field && '' !== $fold) {
                $index = $indexes[$fold] ??= \count($groups);
                $groups[$index] ??= [$group, []];
                $groups[$index][1][$field] = $position;

                continue;
            }

            $clash ??= \in_array(HeaderName::fold($header), $reserved, true) ? $header : null;
            $kept[] = $position;
            $headers[] = $header;
        }

        if ([] === $groups && null === $clash) {
            throw SourceRefused::because(\sprintf('No header is a group, "%s" and a field of the pivot.', $pivot->separator));
        }

        if ([] !== $groups && null !== $clash) {
            throw SourceRefused::because(\sprintf('The header "%s" is also a header of the pivot.', $clash));
        }

        $this->headers = [] === $groups ? $headers : [...$headers, $pivot->header, ...$pivot->fields];
        $this->kept = $kept;
        $this->groups = $groups;
        $this->fieldCount = \count($pivot->fields);
    }

    public function headers(): array
    {
        return $this->headers;
    }

    public function rows(): iterable
    {
        return [] === $this->groups ? $this->source->rows() : $this->pivoted();
    }

    /**
     * @return Generator<int, SourceRow>
     */
    private function pivoted(): Generator
    {
        $line = 1;
        $width = \count($this->source->headers());

        foreach ($this->source->rows() as $row) {
            $kept = array_map(static fn (int $position): string => $row->cells[$position] ?? '', $this->kept);
            // The cells past the header follow each row, so that the plan still refuses them.
            $extra = \array_slice($row->cells, $width);

            foreach ($this->groups as [$group, $positions]) {
                $cells = [];

                for ($field = 0; $field < $this->fieldCount; ++$field) {
                    $cells[] = isset($positions[$field]) ? $row->cells[$positions[$field]] ?? '' : '';
                }

                if (array_all($cells, static fn (string $cell): bool => '' === trim($cell))) {
                    continue;
                }

                yield new SourceRow(++$line, [...$kept, $group, ...$cells, ...$extra], $row->malformed, new RowOrigin($row->origin->line ?? $row->line, $row->origin?->file, $group));
            }
        }
    }
}
