<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Plan;

use Phil\ImportWizard\Contract\KeyLookup;
use Phil\ImportWizard\Contract\RowSource;
use Phil\ImportWizard\Exception\MappingIncomplete;
use Phil\ImportWizard\Exception\SourceRefused;
use Phil\ImportWizard\Profile\ColumnMapping;
use Phil\ImportWizard\Profile\ImportProfile;

/**
 * The dry run: reads every row of a file with a profile and decides, row by row, whether it creates, updates or is
 * refused, without writing anything. It keeps no state between calls.
 */
final readonly class ImportPlanner
{
    /**
     * Plans the file with the profile's mapping, completed by a guess for the columns it leaves unmapped, or with the
     * mapping given. When the lookup also implements `CurrentValues`, each update carries the fields it changes. A profile
     * with a pivot reads the source through it; a profile with a total compares it with the sum of the rows written.
     *
     * @throws SourceRefused     when the file has no header, or none of the profile's pivot
     * @throws MappingIncomplete when a required column has no header
     */
    public function plan(RowSource $source, ImportProfile $profile, KeyLookup $lookup, ?ColumnMapping $mapping = null): ImportPlan
    {
        $source = $profile->pivot?->apply($source) ?? $source;
        $headers = $source->headers();
        $replayed = $mapping ?? $profile->mapping ?? new ColumnMapping();
        $mapping = $replayed->completedFor($headers, $profile);
        $resolved = $mapping->resolve($headers);
        $unexpected = array_diff_key($headers, $replayed->resolve($headers));
        $missing = [];

        foreach ($profile->columns as $column) {
            if ($column->required && !\in_array($column->name, $resolved, true)) {
                $missing[] = $column->name;
            }
        }

        if ([] !== $missing) {
            throw MappingIncomplete::missing($missing);
        }

        $planning = new Planning($profile, $resolved, \count($headers), array_keys($unexpected));

        foreach ($source->rows() as $row) {
            $planning->read($row);
        }

        [$rows, $rejections] = $planning->decide($lookup);
        $samples = $planning->samples();
        $newColumns = [];

        foreach ($unexpected as $position => $header) {
            $newColumns[] = new NewColumn($header, $position, $resolved[$position] ?? null, $samples[$position] ?? []);
        }

        return new ImportPlan($profile, $headers, $mapping, $rows, $rejections, $newColumns, $replayed->absentFrom($headers), $planning->total($rows));
    }
}
