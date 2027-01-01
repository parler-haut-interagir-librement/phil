<?php

declare(strict_types=1);

namespace Phil\OpenData;

use Phil\OpenData\Contract\VersionStore;

/**
 * The versions in memory, for tests and scripts.
 */
final class InMemoryVersionStore implements VersionStore
{
    /** @var array<string, array<string, Version>> by dataset, then by day */
    private array $versions = [];

    public function add(Version $version, array $withdrawn = []): void
    {
        foreach ($withdrawn as $earlier) {
            $this->replace($earlier);
        }

        $this->versions[$version->datasetId][$version->day] = $version;
    }

    public function replace(Version $version): void
    {
        $this->versions[$version->datasetId][$version->day] = $version;
    }

    public function versions(string $datasetId): array
    {
        $versions = $this->versions[$datasetId] ?? [];
        krsort($versions, \SORT_STRING);

        return array_values($versions);
    }
}
