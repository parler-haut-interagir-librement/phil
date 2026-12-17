<?php

declare(strict_types=1);

namespace Phil\OpenData\Contract;

use Phil\OpenData\Dataset;
use Phil\OpenData\Version;

/**
 * The absolute addresses the application serves a dataset at: the catalogues and the descriptions point to them.
 */
interface DatasetUrls
{
    /**
     * The page that presents the dataset to people.
     */
    public function landingPage(Dataset $dataset): string;

    /**
     * The CSV file of the version.
     */
    public function csv(Dataset $dataset, Version $version): string;

    /**
     * The `datapackage.json` of the version.
     */
    public function dataPackage(Dataset $dataset, Version $version): string;
}
