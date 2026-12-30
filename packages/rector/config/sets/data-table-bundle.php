<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\ClassConstFetch\RenameClassConstFetchRector;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\ValueObject\RenameClassAndConstFetch;

return static function (RectorConfig $rectorConfig): void {
    // 0.2: PHP's own \SortDirection, which symfony/polyfill-php86 declares, replaces the enum.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassConstFetchRector::class, [
        new RenameClassAndConstFetch('Phil\DataTableBundle\Application\Query\SortDirection', 'Asc', 'SortDirection', 'Ascending'),
        new RenameClassAndConstFetch('Phil\DataTableBundle\Application\Query\SortDirection', 'Desc', 'SortDirection', 'Descending'),
    ], 'phil/data-table-bundle', '>=0.2');
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\DataTableBundle\Application\Query\SortDirection' => 'SortDirection',
    ], 'phil/data-table-bundle', '>=0.2');
};
