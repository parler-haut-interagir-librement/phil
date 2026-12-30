<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;

return static function (RectorConfig $rectorConfig): void {
    // 0.4: PHP's own \SortDirection, which symfony/polyfill-php86 declares, replaces the enum.
    $rectorConfig->ruleWithConfigurationComposerVersionBound(RenameClassRector::class, [
        'Phil\Enums\Sort\SortDirection' => 'SortDirection',
    ], 'phil/enums', '>=0.4');
};
