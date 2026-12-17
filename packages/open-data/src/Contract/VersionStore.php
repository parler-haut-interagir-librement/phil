<?php

declare(strict_types=1);

namespace Phil\OpenData\Contract;

use Phil\OpenData\Version;

/**
 * Where the dated versions of the datasets are kept, withdrawn ones included.
 */
interface VersionStore
{
    /**
     * Adds a version; a dataset holds one version per day.
     */
    public function add(Version $version): void;

    /**
     * Replaces a version by its withdrawn copy, whose CSV is erased.
     */
    public function replace(Version $version): void;

    /**
     * @return list<Version> the versions of the dataset, the latest day first
     */
    public function versions(string $datasetId): array;
}
