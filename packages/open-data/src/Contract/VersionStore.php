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
     * Adds a version; a dataset holds one version per day. In the same transaction, replaces each version it withdraws by
     * its withdrawn copy: a file is never erased without its successor, nor left beside it.
     *
     * @param list<Version> $withdrawn
     */
    public function add(Version $version, array $withdrawn = []): void;

    /**
     * Replaces a version by its withdrawn copy, whose CSV is erased.
     */
    public function replace(Version $version): void;

    /**
     * @return list<Version> the versions of the dataset, the latest day first
     */
    public function versions(string $datasetId): array;
}
